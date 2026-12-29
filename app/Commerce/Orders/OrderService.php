<?php

namespace App\Commerce\Orders;

use App\Commerce\Catalog\KitComponent;
use App\Commerce\Catalog\Variant;
use App\Commerce\Finance\FinanceService;
use App\Commerce\Inventory\StockService;
use App\Commerce\Returns\OrderReturn;
use App\Commerce\Stores\Store;
use App\Platform\Audit\Audit;
use App\Platform\Context\ExecutionContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Única porta para criar pedidos e mudar o status (docs/09, seção 6.1). O estoque anda junto:
 * pago = baixa; aguardando pagamento = reserva (vence em 48 h); cancelado = devolve ou solta a reserva.
 */
class OrderService
{
    public const RESERVATION_HOURS = 48;

    /** Próximos passos permitidos a partir de cada status. */
    private const FLOW = [
        'paid' => ['in_fulfillment', 'shipped', 'completed'],
        'in_fulfillment' => ['shipped', 'completed'],
        'shipped' => ['completed'],
    ];

    public function __construct(private StockService $stock) {}

    /**
     * @param  array{channel: string, items: array<int, array{variant: Variant, quantity: int, unit_price_cents?: int}>,
     *     customer_id?: ?string, customer?: ?array, paid?: bool, payment_method?: ?string, discount_cents?: int,
     *     shipping_cents?: int, fee_cents?: int, notes?: ?string, external_id?: ?string, placed_at?: Carbon,
     *     shipping_method?: ?string, ship_by?: ?Carbon, shipping_address?: ?array, external_shipment_id?: ?string}  $data
     *
     * Pedido com envio "full" (o marketplace manda do armazém dele) não mexe no estoque da loja.
     */
    public function place(array $data): Order
    {
        if (empty($data['items'])) {
            throw ValidationException::withMessages(['items' => 'O pedido precisa de pelo menos um item.']);
        }

        return DB::transaction(function () use ($data) {
            $customerId = $data['customer_id'] ?? (! empty($data['customer']['name']) ? Customer::create($data['customer'])->id : null);
            $placedAt = $data['placed_at'] ?? now();
            $paid = (bool) ($data['paid'] ?? false);
            $movesStock = ($data['shipping_method'] ?? null) !== 'full';

            if (! empty($data['only_available']) && $movesStock) {
                $this->stock->assertAvailable($data['items'], 'cart');
            }

            $lines = [];
            $subtotal = 0;
            $cost = 0;
            foreach ($data['items'] as $item) {
                $variant = $item['variant']->loadMissing('product');
                $quantity = max(1, (int) $item['quantity']);
                $price = (int) ($item['unit_price_cents'] ?? $variant->price_cents);
                $unitCost = $this->unitCost($variant);
                $lines[] = [$variant, $quantity, $price, $unitCost];
                $subtotal += $price * $quantity;
                $cost += $unitCost * $quantity;
            }

            $discount = min((int) ($data['discount_cents'] ?? 0), $subtotal);
            $shipping = (int) ($data['shipping_cents'] ?? 0);

            $order = Order::create([
                'number' => $this->nextNumber(),
                'channel' => $data['channel'],
                'source' => $data['source'] ?? null,
                'external_id' => $data['external_id'] ?? null,
                'customer_id' => $customerId,
                'status' => $paid ? 'paid' : 'awaiting_payment',
                'payment_method' => $data['payment_method'] ?? null,
                'subtotal_cents' => $subtotal,
                'discount_cents' => $discount,
                'shipping_cents' => $shipping,
                'fee_cents' => (int) ($data['fee_cents'] ?? 0),
                'total_cents' => $subtotal - $discount + $shipping,
                'cost_cents' => $cost,
                'notes' => $data['notes'] ?? null,
                'created_by' => $this->userId(),
                'placed_at' => $placedAt,
                'paid_at' => $paid ? $placedAt : null,
                'reserved_until' => $paid ? null : $placedAt->copy()->addHours(self::RESERVATION_HOURS),
                'shipping_method' => $data['shipping_method'] ?? null,
                'ship_by' => $data['ship_by'] ?? null,
                'shipping_address' => array_filter($data['shipping_address'] ?? [], fn ($v) => filled($v)) ?: null,
                'external_shipment_id' => $data['external_shipment_id'] ?? null,
                'connection_id' => $data['connection_id'] ?? null,
                'external_pack_id' => $data['external_pack_id'] ?? null,
            ]);

            foreach ($lines as [$variant, $quantity, $price, $unitCost]) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'variant_id' => $variant->id,
                    'product_id' => $variant->product_id,
                    'sku' => $variant->sku,
                    'name' => $variant->fullName(),
                    'quantity' => $quantity,
                    'unit_price_cents' => $price,
                    'unit_cost_cents' => $unitCost,
                    'total_cents' => $price * $quantity,
                ]);
                if (! $movesStock) {
                    continue;
                }
                $paid
                    ? $this->stock->sell($variant, $quantity, $order->id)
                    : $this->stock->reserve($variant, $quantity, $order->id);
            }

            Audit::record('commerce.order.placed', subject: $order, metadata: ['channel' => $order->channel, 'total' => $order->total_cents]);

            return $order;
        });
    }

    /**
     * Editar dados do pedido sem mexer nos itens (para trocar peças: cancelar e lançar de novo).
     * Observação e rastreio sempre; forma de pagamento fora do marketplace; desconto e frete só nos
     * pedidos digitados (balcão, WhatsApp, Instagram): nos outros vêm do canal ou o cliente já viu o Pix.
     *
     * @param  array{notes?: ?string, tracking_code?: ?string, payment_method?: ?string, discount_cents?: ?int, shipping_cents?: ?int,
     *     shipping_method?: ?string, shipping_address?: ?array}  $data
     */
    public function updateDetails(Order $order, array $data): void
    {
        if ($order->status === 'canceled') {
            throw ValidationException::withMessages(['order' => 'Pedido cancelado não se edita.']);
        }

        $changes = [];
        foreach (['notes', 'tracking_code'] as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = $data[$field];
            }
        }
        // Forma de envio e endereço: "full" só vem do canal (trocar de/para Full mudaria quem baixa o estoque).
        if (array_key_exists('shipping_method', $data) && ! $order->isFull() && $data['shipping_method'] !== 'full') {
            $changes['shipping_method'] = $data['shipping_method'] ?: null;
        }
        if (array_key_exists('shipping_address', $data)) {
            $changes['shipping_address'] = array_filter($data['shipping_address'] ?? [], fn ($v) => filled($v)) ?: null;
        }
        if (! empty($data['payment_method']) && $data['payment_method'] !== 'marketplace' && $order->payment_method !== 'marketplace') {
            $changes['payment_method'] = $data['payment_method'];
        }
        if (in_array($order->channel, Order::MANUAL_CHANNELS, true) && (array_key_exists('discount_cents', $data) || array_key_exists('shipping_cents', $data))) {
            $discount = min(max(0, (int) ($data['discount_cents'] ?? $order->discount_cents)), $order->subtotal_cents);
            $shipping = max(0, (int) ($data['shipping_cents'] ?? $order->shipping_cents));
            $changes += ['discount_cents' => $discount, 'shipping_cents' => $shipping, 'total_cents' => $order->subtotal_cents - $discount + $shipping];
        }

        $before = $order->only(array_keys($changes));
        $order->update($changes);
        Audit::record('commerce.order.edited', subject: $order, metadata: ['before' => $before, 'after' => $order->only(array_keys($changes))]);
    }

    public function markPaid(Order $order, ?string $method = null): void
    {
        DB::transaction(function () use ($order, $method) {
            $this->lock($order);
            $this->guardStatus($order, ['awaiting_payment'], 'confirmar o pagamento');
            $this->stock->sellReserved($order->id);
            $order->update(['status' => 'paid', 'paid_at' => now(), 'reserved_until' => null, 'payment_method' => $method ?? $order->payment_method]);
            Audit::record('commerce.order.paid', subject: $order);
        });
    }

    public function advance(Order $order, string $to, ?string $tracking = null): void
    {
        DB::transaction(fn () => $this->moveTo($order, $to, $tracking));
    }

    private function moveTo(Order $order, string $to, ?string $tracking): void
    {
        $this->lock($order);
        if (! in_array($to, self::FLOW[$order->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => 'O pedido não pode ir de "'.$order->statusLabel().'" para "'.(Order::STATUSES[$to] ?? $to).'".']);
        }

        $changes = ['status' => $to];
        if ($to === 'shipped') {
            $changes += ['shipped_at' => now(), 'tracking_code' => $tracking ?: $order->tracking_code];
        }
        if ($to === 'completed') {
            $changes += ['completed_at' => now(), 'shipped_at' => $order->shipped_at ?? now()];
        }

        $from = $order->status;
        $order->update($changes);
        Audit::record('commerce.order.status', subject: $order, metadata: ['from' => $from, 'to' => $to]);
    }

    /** @param  bool  $onlyUnpaid  reserva vencida: se o pagamento entrou neste meio-tempo, não cancela */
    public function cancel(Order $order, ?string $reason = null, bool $onlyUnpaid = false): void
    {
        DB::transaction(function () use ($order, $reason, $onlyUnpaid) {
            $this->lock($order);
            $this->guardStatus($order, $onlyUnpaid ? ['awaiting_payment'] : ['awaiting_payment', 'paid', 'in_fulfillment', 'shipped'], 'cancelar');
            if (! $order->connection_id && OrderReturn::where('order_id', $order->id)->where('status', 'requested')->exists()) {
                throw ValidationException::withMessages(['status' => 'O cliente pediu a devolução deste pedido. Conclua por "Devolução", para o dinheiro também ficar registrado.']);
            }
            $this->stock->undo($order->id);

            $notes = trim(($order->notes ? $order->notes."\n" : '').($reason ? 'Cancelado: '.$reason : ''));
            $order->update(['status' => 'canceled', 'canceled_at' => now(), 'reserved_until' => null, 'notes' => $notes ?: null]);
            app(FinanceService::class)->cancelOrderReceivables($order); // parcelas do crediário
            Audit::record('commerce.order.canceled', subject: $order, metadata: ['reason' => $reason]);
        });
    }

    /**
     * Troca de peça (ex.: a cliente pediu M e quer G). A peça devolvida volta ao estoque (movimento "Troca")
     * e a nova sai; com o pedido ainda sem pagamento, só troca a reserva. Trocar parte da quantidade divide
     * o item. O preço muda só nos pedidos digitados (nos outros vale o que o canal cobrou).
     */
    public function exchangeItem(Order $order, OrderItem $item, Variant $new, int $quantity, ?int $unitPriceCents = null): void
    {
        DB::transaction(function () use ($order, $item, $new, $quantity, $unitPriceCents) {
            $this->lock($order);
            $this->swap($order, $item->refresh(), $new, $quantity, $unitPriceCents);
        });
    }

    private function swap(Order $order, OrderItem $item, Variant $new, int $quantity, ?int $unitPriceCents): void
    {
        if ($order->status === 'canceled') {
            throw ValidationException::withMessages(['exchange' => 'Pedido cancelado não tem troca.']);
        }
        if ($order->isFull()) {
            throw ValidationException::withMessages(['exchange' => 'Pedido Full sai do armazém do marketplace: a troca é feita por lá.']);
        }
        if ($item->order_id !== $order->id || ! $item->variant_id) {
            throw ValidationException::withMessages(['exchange' => 'Esse item não pode ser trocado.']);
        }
        if ($quantity < 1 || $quantity > $item->remaining()) {
            throw ValidationException::withMessages(['exchange' => "Dá para trocar de 1 a {$item->remaining()} unidade(s) deste item."]);
        }
        if ($new->id === $item->variant_id) {
            throw ValidationException::withMessages(['exchange' => 'Escolha uma peça diferente da que está no pedido.']);
        }
        if ($new->status !== 'active') {
            throw ValidationException::withMessages(['exchange' => "{$new->sku} está desativada."]);
        }

        DB::transaction(function () use ($order, $item, $new, $quantity, $unitPriceCents) {
            $old = $item->variant;
            $new->loadMissing('product');
            if ($order->status === 'awaiting_payment') {
                $this->stock->release($old, $quantity, $order->id);
                $this->stock->reserve($new, $quantity, $order->id);
            } else {
                $this->stock->restock($old, $quantity, $order->id, 'troca');
                $this->stock->sell($new, $quantity, $order->id);
            }

            $price = in_array($order->channel, Order::MANUAL_CHANNELS, true) && $unitPriceCents !== null ? max(0, $unitPriceCents) : $item->unit_price_cents;
            $line = ['variant_id' => $new->id, 'product_id' => $new->product_id, 'sku' => $new->sku, 'name' => $new->fullName(),
                'quantity' => $quantity, 'unit_price_cents' => $price, 'unit_cost_cents' => $this->unitCost($new), 'total_cents' => $price * $quantity];

            if ($quantity === $item->quantity) {
                $item->update($line);
            } else {
                $item->update(['quantity' => $item->quantity - $quantity, 'total_cents' => $item->unit_price_cents * ($item->quantity - $quantity)]);
                OrderItem::create($line + ['order_id' => $order->id]);
            }

            $items = $order->items()->get();
            $subtotal = (int) $items->sum('total_cents');
            $discount = min($order->discount_cents, $subtotal);
            $note = 'Troca em '.now()->timezone('America/Sao_Paulo')->format('d/m/Y').": {$quantity}× {$old->sku} → {$new->sku}";
            $order->update([
                'subtotal_cents' => $subtotal,
                'discount_cents' => $discount,
                'total_cents' => $subtotal - $discount + $order->shipping_cents,
                'cost_cents' => (int) $items->sum(fn (OrderItem $i) => $i->unit_cost_cents * $i->quantity),
                'notes' => trim(($order->notes ? $order->notes."\n" : '').$note),
            ]);
            Audit::record('commerce.order.exchanged', subject: $order, metadata: ['from' => $old->sku, 'to' => $new->sku, 'quantity' => $quantity]);
        });
    }

    /** Custo da unidade: o da variante, ou a soma das peças no kit. */
    private function unitCost(Variant $variant): int
    {
        if (! $variant->is_kit) {
            return (int) $variant->cost_cents;
        }

        return (int) KitComponent::with('component')->where('kit_variant_id', $variant->id)->get()
            ->sum(fn (KitComponent $c) => (int) $c->component?->cost_cents * $c->quantity);
    }

    private function nextNumber(): int
    {
        // Trava a loja para dois pedidos simultâneos não pegarem o mesmo número.
        Store::lockForUpdate()->first();

        return ((int) Order::max('number')) + 1;
    }

    /** Trava o pedido e relê a situação: dois cliques (ou duas pessoas) não baixam nem devolvem a mesma peça duas vezes. */
    private function lock(Order $order): void
    {
        $order->setRawAttributes(Order::whereKey($order->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
    }

    private function guardStatus(Order $order, array $allowed, string $action): void
    {
        if (! in_array($order->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => "Não dá para {$action} um pedido \"{$order->statusLabel()}\"."]);
        }
    }

    private function userId(): ?string
    {
        $context = ExecutionContext::current();

        return $context->principalType === ExecutionContext::PRINCIPAL_USER ? $context->principalId : null;
    }
}
