<?php

namespace App\Commerce\Orders;

use App\Commerce\Finance\Receivable;
use App\Commerce\Fiscal\FiscalDocument;
use App\Commerce\Returns\OrderReturn;
use App\Platform\Organizations\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pedido de qualquer canal, numa fila só. Só OrderService muda o status (e o estoque junto).
 */
class Order extends Model
{
    use BelongsToOrganization, HasUlids;

    public const STATUSES = [
        'awaiting_payment' => 'Aguardando pagamento',
        'paid' => 'Pago',
        'in_fulfillment' => 'Separando',
        'shipped' => 'Enviado',
        'completed' => 'Concluído',
        'canceled' => 'Cancelado',
    ];

    public const CHANNELS = [
        'balcao' => 'Balcão',
        'whatsapp' => 'WhatsApp',
        'instagram' => 'Instagram',
        'loja' => 'Loja própria',
        'consignacao' => 'Consignação (maleta)',
        'mercadolivre' => 'Mercado Livre',
        'shopee' => 'Shopee',
        'magalu' => 'Magalu',
        'shein' => 'Shein',
    ];

    /** Canais que entram por digitação no sistema (os outros chegam pelos conectores). */
    public const MANUAL_CHANNELS = ['balcao', 'whatsapp', 'instagram'];

    public const PAYMENT_METHODS = [
        'pix' => 'Pix',
        'cartao_credito' => 'Cartão de crédito',
        'cartao_debito' => 'Cartão de débito',
        'dinheiro' => 'Dinheiro',
        'boleto' => 'Boleto',
        'crediario' => 'Crediário / fiado (parcelas)',
        'marketplace' => 'Pelo marketplace',
    ];

    /**
     * Como o pedido sai (expedição). Full = o marketplace envia do armazém dele: não passa pela expedição
     * nem mexe no estoque da loja.
     */
    public const SHIPPING_METHODS = [
        'coleta' => 'Coleta do marketplace',
        'agencia' => 'Postagem em agência ou ponto',
        'flex' => 'Flex (entrega no mesmo dia)',
        'full' => 'Full (armazém do marketplace)',
        'correios' => 'Correios',
        'transportadora' => 'Transportadora',
        'local' => 'Entrega local / motoboy',
        'retirada' => 'Retirada na loja',
    ];

    /** Pedidos que contam como venda no financeiro. */
    public const SOLD = ['paid', 'in_fulfillment', 'shipped', 'completed'];

    protected $table = 'commerce_orders';

    protected $fillable = [
        'source', 'courier_id', 'courier_name',
        'number', 'channel', 'external_id', 'customer_id', 'status', 'payment_method', 'subtotal_cents', 'discount_cents',
        'shipping_cents', 'fee_cents', 'total_cents', 'cost_cents', 'tracking_code', 'notes', 'created_by', 'placed_at',
        'paid_at', 'shipped_at', 'completed_at', 'canceled_at', 'reserved_until',
        'shipping_method', 'ship_by', 'picked_at', 'checked_at', 'shipping_address', 'external_shipment_id', 'connection_id', 'external_pack_id',
        'returned_cents', 'returned_cost_cents',
    ];

    protected function casts(): array
    {
        return [
            'placed_at' => 'datetime', 'paid_at' => 'datetime', 'shipped_at' => 'datetime', 'completed_at' => 'datetime',
            'canceled_at' => 'datetime', 'reserved_until' => 'datetime',
            'ship_by' => 'datetime', 'picked_at' => 'datetime', 'checked_at' => 'datetime', 'shipping_address' => 'array',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function receivables(): HasMany
    {
        return $this->hasMany(Receivable::class)->orderBy('due_date');
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(\App\Commerce\Channels\ChannelConnection::class, 'connection_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function fiscalDocuments(): HasMany
    {
        return $this->hasMany(FiscalDocument::class);
    }

    /** Notas que valem (autorizadas ou processando); recusadas e canceladas não contam como "tem nota". */
    public function invoices(): HasMany
    {
        return $this->hasMany(FiscalDocument::class)->whereIn('status', ['authorized', 'processing']);
    }

    public function scopeSold(Builder $query): void
    {
        $query->whereIn('status', self::SOLD);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class)->latest()->orderByDesc('id');
    }

    /** Todas as peças voltaram. */
    public function isFullyReturned(): bool
    {
        return $this->items->isNotEmpty() && $this->items->every(fn (OrderItem $i) => $i->remaining() === 0);
    }

    /** Total da venda menos o que foi devolvido ao comprador. */
    public function netCents(): int
    {
        return $this->total_cents - (int) $this->returned_cents;
    }

    /** Lucro bruto: total − devoluções − frete cobrado − taxas do canal − custo das mercadorias que não voltaram. */
    public function profitCents(): int
    {
        return $this->netCents() - $this->shipping_cents - $this->fee_cents - $this->cost_cents + (int) $this->returned_cost_cents;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function channelLabel(): string
    {
        return self::CHANNELS[$this->channel] ?? $this->channel;
    }

    public function shippingLabel(): ?string
    {
        return $this->shipping_method ? (self::SHIPPING_METHODS[$this->shipping_method] ?? $this->shipping_method) : null;
    }

    /** Full: o marketplace guarda, separa e envia. A loja não separa nem baixa estoque. */
    public function isFull(): bool
    {
        return $this->shipping_method === 'full';
    }

    /** Entrega na cidade ainda por fazer: a loja pode chamar um entregador do Commerce da Cidade. */
    public function canCallCourier(): bool
    {
        return $this->shipping_method === 'local' && in_array($this->status, ['paid', 'in_fulfillment', 'shipped'], true);
    }

    /** Etapa na expedição: para separar, separando, conferido (pronto para despachar). */
    public function fulfillmentStage(): ?string
    {
        return match (true) {
            $this->status === 'paid' => 'separar',
            $this->status === 'in_fulfillment' && ! $this->checked_at => 'separando',
            $this->status === 'in_fulfillment' => 'despachar',
            default => null,
        };
    }

    public function isLate(): bool
    {
        return $this->ship_by !== null && $this->ship_by->isPast() && in_array($this->status, ['paid', 'in_fulfillment'], true);
    }

    /**
     * Endereço de entrega em linhas (para etiqueta e tela). Aceita endereço estruturado (marketplace) ou texto livre.
     *
     * @return string[]
     */
    public function addressLines(): array
    {
        $a = $this->shipping_address ?? [];
        if ($a === []) {
            return [];
        }

        $street = trim(implode(', ', array_filter([$a['street'] ?? null, $a['number'] ?? null, $a['complement'] ?? null])));
        $city = trim(implode(' / ', array_filter([$a['city'] ?? null, $a['state'] ?? null])));

        return array_values(array_filter([
            $street ?: null,
            $a['district'] ?? null,
            $a['text'] ?? null,
            trim($city.(! empty($a['zip']) ? ' · CEP '.$a['zip'] : '')) ?: null,
        ]));
    }
}
