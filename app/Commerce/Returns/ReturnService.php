<?php

namespace App\Commerce\Returns;

use App\Commerce\Finance\FinanceService;
use App\Commerce\Finance\Receivable;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderService;
use App\Platform\Audit\Audit;
use App\Platform\Context\ExecutionContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Única porta das devoluções. Numa transação só: a peça volta ao estoque (ou sai como perda, se veio com defeito), o
 * pedido guarda quanto voltou (os relatórios descontam) e o dinheiro vira conta a pagar ou abate as parcelas em aberto.
 * A Foxy não devolve dinheiro: a loja faz o Pix e dá baixa.
 */
class ReturnService
{
    /** CDC, art. 49: 7 dias a partir do recebimento. */
    public const REGRET_DAYS = 7;

    /** CDC, art. 26, II: 90 dias para reclamar de defeito em produto durável. */
    public const DEFECT_DAYS = 90;

    public function __construct(private StockService $stock, private FinanceService $finance, private OrderService $orders) {}

    /** Motivos que o comprador pode escolher agora na página do pedido. @return array<string, string> */
    public static function buyerKinds(Order $order): array
    {
        if ($order->channel !== 'loja' || ! in_array($order->status, Order::SOLD, true) || $order->isFullyReturned()) {
            return [];
        }
        $within = fn (int $days) => $order->completed_at === null || $order->completed_at->copy()->addDays($days)->endOfDay()->isFuture();

        return array_filter(OrderReturn::KINDS, fn ($k) => match ($k) {
            'arrependimento' => $within(self::REGRET_DAYS),
            'defeito' => $within(self::DEFECT_DAYS),
            default => false,
        }, ARRAY_FILTER_USE_KEY);
    }

    public function request(Order $order, string $kind, ?string $reason, ?string $pixKey): OrderReturn
    {
        return DB::transaction(function () use ($order, $kind, $reason, $pixKey) {
            $order = $this->lock($order);
            if ($open = $this->open($order)) {
                return $open; // segundo clique
            }
            if (! isset(self::buyerKinds($order)[$kind])) {
                throw ValidationException::withMessages(['kind' => 'O prazo para este pedido pela página terminou. Fale com a loja pelo WhatsApp.']);
            }
            $return = OrderReturn::create(['order_id' => $order->id, 'status' => 'requested', 'origin' => 'buyer', 'kind' => $kind, 'reason' => $reason, 'pix_key' => $pixKey]);
            Audit::record('commerce.return.requested', subject: $order, metadata: ['kind' => $kind]);

            return $return;
        });
    }

    /**
     * Conclui a devolução (do pedido em aberto do comprador, ou lançada pela loja).
     *
     * @param  array<string, array{quantity: int, damaged?: bool}>  $items  item do pedido => quanto voltou
     * @param  array{kind: string, reason?: ?string, shipping?: bool, refund_cents?: ?int, refunded?: bool, method?: ?string}  $data
     */
    public function complete(Order $order, array $items, array $data): OrderReturn
    {
        return DB::transaction(function () use ($order, $items, $data) {
            $order = $this->lock($order);
            if (! in_array($order->status, Order::SOLD, true)) {
                throw ValidationException::withMessages(['return' => 'Só dá para devolver pedido pago. Se ainda não foi pago, cancele o pedido.']);
            }

            $all = $order->items()->with('variant')->get();
            $lines = [];
            $gross = $cost = 0;
            foreach ($all as $item) {
                $quantity = (int) ($items[$item->id]['quantity'] ?? 0);
                if ($quantity === 0) {
                    continue;
                }
                if ($quantity < 0 || $quantity > $item->remaining()) {
                    throw ValidationException::withMessages(['return' => "{$item->name}: dá para devolver até {$item->remaining()}."]);
                }
                $damaged = ! empty($items[$item->id]['damaged']);
                if ($item->variant && ! $order->isFull()) {
                    $this->stock->restock($item->variant, $quantity, $order->id, 'devolucao');
                    if ($damaged) {
                        $this->stock->correct($item->variant, -$quantity, "Voltou com defeito, pedido #{$order->number}");
                    }
                }
                $item->update(['returned_quantity' => $item->returned_quantity + $quantity]);
                $gross += $item->unit_price_cents * $quantity;
                $cost += $damaged ? 0 : $item->unit_cost_cents * $quantity;
                $lines[] = ['item_id' => $item->id, 'name' => $item->name, 'quantity' => $quantity, 'damaged' => $damaged, 'cost_cents' => $damaged ? 0 : $item->unit_cost_cents * $quantity];
            }
            if ($lines === []) {
                throw ValidationException::withMessages(['return' => 'Diga quantas peças voltaram.']);
            }

            $done = OrderReturn::where('order_id', $order->id)->where('status', 'done')->get();
            $everything = $all->every(fn ($i) => $i->remaining() === 0);
            // Desconto do pedido entra na proporção; a última devolução fecha os centavos.
            $goods = $everything
                ? max(0, $order->total_cents - $order->shipping_cents - (int) $done->sum('goods_cents'))
                : $gross - (int) round($order->discount_cents * $gross / max(1, $order->subtotal_cents));
            $shipping = ! empty($data['shipping']) ? max(0, $order->shipping_cents - (int) $done->sum('shipping_cents')) : 0;
            $refund = $data['refund_cents'] ?? $goods + $shipping;
            if ($refund < 0 || $refund > $order->netCents()) {
                throw ValidationException::withMessages(['refund' => 'O valor a devolver vai de zero ao total que ainda não foi devolvido.']);
            }

            $abated = $payable = null;
            if ($refund > 0 && ! $order->connection_id && $order->payment_method !== 'marketplace') {
                $abated = $this->abate($order, $refund);
                if ($refund > $abated) {
                    [$payable] = $this->finance->payables(['description' => "Devolução do pedido #{$order->number}", 'supplier' => $order->customer?->name, 'category' => 'devolucao',
                        'amount_cents' => $refund - $abated, 'due_date' => today()]);
                    if (! empty($data['refunded'])) {
                        $this->finance->pay($payable, null, $data['method'] ?? null);
                    }
                }
            }

            $return = $this->open($order) ?? new OrderReturn(['order_id' => $order->id, 'origin' => 'store', 'created_by' => $this->userId()]);
            $return->fill([
                'status' => 'done', 'kind' => $data['kind'], 'items' => $lines, 'goods_cents' => $goods, 'shipping_cents' => $shipping, 'refund_cents' => $refund,
                'receivable_cents' => $abated ?? 0, 'payable_id' => $payable?->id, 'done_at' => now(),
            ]);
            $return->origin === 'buyer' ? $return->answer = $data['reason'] ?? null : $return->reason = $data['reason'] ?? null;
            $return->save();
            $order->update(['returned_cents' => $order->returned_cents + $refund, 'returned_cost_cents' => $order->returned_cost_cents + $cost]);
            Audit::record('commerce.return.completed', subject: $order, metadata: ['refund' => $refund, 'items' => count($lines)]);

            // Voltou tudo antes de sair da loja: o pedido sai da fila de separação.
            if ($everything && in_array($order->status, ['paid', 'in_fulfillment'], true)) {
                $this->orders->cancel($order, 'devolvido');
            }

            return $return;
        });
    }

    public function refuse(OrderReturn $return, string $answer): void
    {
        DB::transaction(function () use ($return, $answer) {
            $order = $this->lock($return->order);
            $return->refresh();
            if ($return->status !== 'requested') {
                throw ValidationException::withMessages(['return' => 'Este pedido de devolução já foi respondido.']);
            }
            $return->update(['status' => 'refused', 'answer' => $answer, 'pix_key' => null]);
            Audit::record('commerce.return.refused', subject: $order, metadata: ['answer' => $answer]);
        });
    }

    /** Lançou errado: a peça sai de novo, o pedido volta ao valor cheio e a conta a pagar é cancelada. */
    public function undo(OrderReturn $return): void
    {
        DB::transaction(function () use ($return) {
            $order = $this->lock($return->order);
            $return->refresh();
            if ($return->status !== 'done' || $order->status === 'canceled') {
                throw ValidationException::withMessages(['return' => 'Esta devolução não pode ser desfeita. Se o pedido foi cancelado, lance um pedido novo.']);
            }
            $items = $order->items()->with('variant')->get()->keyBy('id');
            $cost = 0;
            foreach ($return->items as $line) {
                $item = $items->get($line['item_id']) ?? throw ValidationException::withMessages(['return' => 'O item mudou depois da devolução. Ajuste o estoque à mão.']);
                if ($item->variant && ! $order->isFull()) {
                    $this->stock->sell($item->variant, $line['quantity'], $order->id);
                    if ($line['damaged']) {
                        $this->stock->correct($item->variant, $line['quantity'], "Devolução desfeita, pedido #{$order->number}");
                    }
                }
                $item->update(['returned_quantity' => max(0, $item->returned_quantity - $line['quantity'])]);
                $cost += $line['cost_cents'];
            }
            if ($payable = $return->payable) {
                if ($payable->status === 'pago') {
                    $this->finance->reopenPayable($payable);
                }
                if ($payable->fresh()->isOpen()) {
                    $this->finance->cancelPayable($payable->fresh());
                }
            }
            if ($return->receivable_cents > 0) {
                $this->finance->installments(['description' => "Pedido #{$order->number} (devolução desfeita)"], $return->receivable_cents, 1, today(), $order);
            }
            $order->update(['returned_cents' => max(0, $order->returned_cents - $return->refund_cents), 'returned_cost_cents' => max(0, $order->returned_cost_cents - $cost)]);
            $return->update(['status' => 'undone']);
            Audit::record('commerce.return.undone', subject: $order);
        });
    }

    /** Crediário: tira primeiro do que o cliente ainda deve, da última parcela para a primeira. */
    private function abate(Order $order, int $cents): int
    {
        $left = $cents;
        foreach (Receivable::open()->where('order_id', $order->id)->orderByDesc('due_date')->orderByDesc('id')->lockForUpdate()->get() as $receivable) {
            if ($left === 0) {
                break;
            }
            $take = min($left, $receivable->amount_cents);
            $take === $receivable->amount_cents ? $this->finance->cancelReceivable($receivable) : $receivable->update(['amount_cents' => $receivable->amount_cents - $take]);
            $left -= $take;
        }

        return $cents - $left;
    }

    private function open(Order $order): ?OrderReturn
    {
        return OrderReturn::where('order_id', $order->id)->where('status', 'requested')->first();
    }

    private function lock(Order $order): Order
    {
        return Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    private function userId(): ?string
    {
        $context = ExecutionContext::current();

        return $context->principalType === ExecutionContext::PRINCIPAL_USER ? $context->principalId : null;
    }
}
