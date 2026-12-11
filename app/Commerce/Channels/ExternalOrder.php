<?php

namespace App\Commerce\Channels;

use Illuminate\Support\Carbon;

/**
 * Pedido como o canal informa, já traduzido pelo conector. Itens pelo SKU do Foxy (o conector manda o SKU
 * como "seller sku" ao publicar, então ele volta igual).
 */
final readonly class ExternalOrder
{
    /**
     * @param  array<int, array{sku: string, quantity: int, unit_price_cents: int, listing_id?: ?string, variation_id?: ?string}>  $items
     * @param  string  $status  paid | canceled | pending
     * @param  ?string  $shippingMethod  chave de Order::SHIPPING_METHODS (coleta, agencia, flex, full...)
     * @param  ?string  $shippingStatus  shipped | delivered | null (ainda não saiu)
     * @param  array{name?: ?string, street?: ?string, number?: ?string, complement?: ?string, district?: ?string, city?: ?string, state?: ?string, zip?: ?string, phone?: ?string}  $address
     */
    public function __construct(
        public string $externalId,
        public string $status,
        public array $items,
        public Carbon $placedAt,
        public int $feeCents = 0,
        public int $shippingCents = 0,
        public ?string $buyerName = null,
        public ?string $buyerEmail = null,
        public ?string $city = null,
        public ?string $state = null,
        public ?string $shipmentId = null,
        public ?string $shippingMethod = null,
        public ?Carbon $shipBy = null,
        public ?string $shippingStatus = null,
        public ?string $trackingCode = null,
        public array $address = [],
        public ?string $buyerDocument = null,
        public ?string $packId = null,
    ) {}
}
