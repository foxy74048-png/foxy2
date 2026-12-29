<?php

namespace App\Commerce\Fulfillment;

use App\Commerce\Catalog\KitComponent;
use App\Commerce\Catalog\Variant;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderService;
use App\Platform\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Expedição (docs/09, seção 12): separar em lote, lista de separação somada por peça, conferência pelo leitor
 * de código de barras e despacho em lote. O status anda sempre pelo OrderService.
 *
 * Etapas: pago = "para separar" → in_fulfillment = "separando" → conferido (checked_at) = "pronto para despachar"
 * → enviado. Pedido do Full não passa por aqui (o marketplace separa e envia).
 */
class FulfillmentService
{
    public const STAGES = ['separar' => 'Para separar', 'separando' => 'Separando', 'despachar' => 'Prontos para despachar'];

    public function __construct(private OrderService $orders) {}

    /** Pedidos na expedição, do prazo mais curto para o mais longo (sem prazo por último, pelo mais antigo). */
    public function queue(?string $stage = null, ?string $method = null, ?string $channel = null): Builder
    {
        return Order::query()
            ->whereIn('status', ['paid', 'in_fulfillment'])
            ->where(fn ($q) => $q->whereNull('shipping_method')->orWhere('shipping_method', '!=', 'full'))
            ->when($stage === 'separar', fn ($q) => $q->where('status', 'paid'))
            ->when($stage === 'separando', fn ($q) => $q->where('status', 'in_fulfillment')->whereNull('checked_at'))
            ->when($stage === 'despachar', fn ($q) => $q->where('status', 'in_fulfillment')->whereNotNull('checked_at'))
            ->when($method === 'sem', fn ($q) => $q->whereNull('shipping_method'))
            ->when($method && $method !== 'sem', fn ($q) => $q->where('shipping_method', $method))
            ->when($channel, fn ($q) => $q->where('channel', $channel))
            ->orderByRaw('case when ship_by is null then 1 else 0 end')
            ->orderBy('ship_by')
            ->orderBy('placed_at');
    }

    /**
     * Contagem por etapa e por forma de envio, e quantos estão atrasados ou vencem hoje.
     *
     * @return array{stages: array<string, int>, methods: array<string, int>, late: int, today: int}
     */
    public function summary(): array
    {
        $orders = $this->queue()->get(['id', 'status', 'checked_at', 'shipping_method', 'ship_by']);

        return [
            'stages' => collect(self::STAGES)->map(fn ($label, $stage) => $orders->filter(fn (Order $o) => $o->fulfillmentStage() === $stage)->count())->all(),
            'methods' => $orders->groupBy(fn (Order $o) => $o->shipping_method ?? 'sem')->map->count()->all(),
            'late' => $orders->filter(fn (Order $o) => $o->isLate())->count(),
            'today' => $orders->filter(fn (Order $o) => $o->ship_by && ! $o->isLate() && $o->ship_by->isToday())->count(),
        ];
    }

    /**
     * Começa a separar: pedidos pagos passam para "Separando". Devolve quantos mudaram.
     *
     * @param  Collection<int, Order>  $orders
     */
    public function startPicking(Collection $orders): int
    {
        $moved = 0;
        foreach ($orders as $order) {
            if ($order->status === 'paid' && ! $order->isFull()) {
                $this->orders->advance($order, 'in_fulfillment');
                $order->update(['picked_at' => now()]);
                $moved++;
            }
        }

        return $moved;
    }

    /**
     * Lista de separação: cada peça uma vez, com a quantidade somada e os pedidos onde vai. Kit vira as peças.
     *
     * @param  Collection<int, Order>  $orders
     * @return Collection<int, array{sku: string, name: string, gtin: ?string, quantity: int, orders: int[]}>
     */
    public function pickingList(Collection $orders): Collection
    {
        $lines = [];
        foreach ($orders as $order) {
            foreach ($this->units($order) as $unit) {
                $key = $unit['variant_id'] ?? 'sku:'.$unit['sku'];
                $lines[$key] ??= ['sku' => $unit['sku'], 'name' => $unit['name'], 'gtin' => $unit['gtin'], 'quantity' => 0, 'orders' => []];
                $lines[$key]['quantity'] += $unit['quantity'];
                $lines[$key]['orders'][] = $order->number;
            }
        }

        return collect($lines)->map(fn ($l) => ['orders' => array_values(array_unique($l['orders']))] + $l)
            ->sortBy(fn ($l) => Str::lower($l['name']).' '.$l['sku'])->values();
    }

    /**
     * O que precisa estar na caixa do pedido, peça a peça (kit aberto nas peças; o que foi devolvido não vai).
     *
     * @return array<int, array{variant_id: ?string, sku: string, name: string, gtin: ?string, quantity: int}>
     */
    public function units(Order $order): array
    {
        $order->loadMissing('items.variant');
        $units = [];
        foreach ($order->items as $item) {
            if ($item->remaining() === 0) {
                continue;
            }
            $variant = $item->variant;
            if ($variant?->is_kit) {
                foreach (KitComponent::with('component.product')->where('kit_variant_id', $variant->id)->get() as $piece) {
                    if ($piece->component) {
                        $this->addUnit($units, $piece->component, $piece->quantity * $item->remaining());
                    }
                }

                continue;
            }
            if ($variant) {
                $this->addUnit($units, $variant, $item->remaining(), $item->name);

                continue;
            }
            $units['sku:'.$item->sku] = ['variant_id' => null, 'sku' => $item->sku, 'name' => $item->name, 'gtin' => null, 'quantity' => $item->remaining()];
        }

        return array_values($units);
    }

    /**
     * Conferência: os códigos lidos (código de barras ou SKU, um por leitura) precisam bater com as peças do pedido.
     * Bateu = pedido "pronto para despachar".
     *
     * @param  string[]  $codes
     */
    public function check(Order $order, array $codes): void
    {
        if (! in_array($order->status, ['paid', 'in_fulfillment'], true) || $order->isFull()) {
            throw ValidationException::withMessages(['codes' => 'Este pedido não está na expedição.']);
        }

        $units = $this->units($order);
        $count = array_fill(0, count($units), 0);
        $unknown = [];
        foreach ($codes as $code) {
            $code = Str::upper(trim((string) $code));
            if ($code === '') {
                continue;
            }
            $index = collect($units)->search(fn ($u) => $code === Str::upper($u['sku']) || ($u['gtin'] && $code === $u['gtin']));
            $index === false ? $unknown[] = $code : $count[$index]++;
        }

        $problems = [];
        if ($unknown) {
            $problems[] = 'Não são deste pedido: '.implode(', ', array_unique($unknown)).'.';
        }
        foreach ($units as $i => $unit) {
            if ($count[$i] !== $unit['quantity']) {
                $problems[] = "{$unit['name']} ({$unit['sku']}): lidas {$count[$i]} de {$unit['quantity']}.";
            }
        }
        if ($problems) {
            throw ValidationException::withMessages(['codes' => implode(' ', $problems)]);
        }

        DB::transaction(function () use ($order) {
            if ($order->status === 'paid') {
                $this->orders->advance($order, 'in_fulfillment');
                $order->picked_at ??= now();
            }
            $order->update(['checked_at' => now(), 'picked_at' => $order->picked_at ?? now()]);
            Audit::record('commerce.order.checked', subject: $order);
        });
    }

    /** Conferir sem leitor (pedido pequeno, peça sem etiqueta): a pessoa confirma que olhou tudo. */
    public function confirmWithoutScan(Order $order): void
    {
        $this->check($order, collect($this->units($order))->flatMap(fn ($u) => array_fill(0, $u['quantity'], $u['sku']))->all());
    }

    /**
     * Despacha em lote: enviado, com o rastreio de cada pedido (quando houver). Devolve quantos foram.
     *
     * @param  Collection<int, Order>  $orders
     * @param  array<string, ?string>  $tracking  id do pedido => código de rastreio
     */
    public function ship(Collection $orders, array $tracking = []): int
    {
        $shipped = 0;
        foreach ($orders as $order) {
            if (in_array($order->status, ['paid', 'in_fulfillment'], true)) {
                $this->orders->advance($order, 'shipped', trim((string) ($tracking[$order->id] ?? '')) ?: null);
                $shipped++;
            }
        }

        return $shipped;
    }

    private function addUnit(array &$units, Variant $variant, int $quantity, ?string $name = null): void
    {
        $variant->loadMissing('product');
        $units[$variant->id] ??= ['variant_id' => $variant->id, 'sku' => $variant->sku, 'name' => $name ?? $variant->fullName(), 'gtin' => $variant->gtin, 'quantity' => 0];
        $units[$variant->id]['quantity'] += $quantity;
    }
}
