<?php

namespace App\Commerce\Channels;

/**
 * Canal que entrega a etiqueta de envio pronta (Mercado Envios, Shopee Xpress...). Opcional no conector.
 */
interface ProvidesShippingLabels
{
    /**
     * Etiquetas de vários envios num arquivo só, para imprimir de uma vez.
     *
     * @param  string[]  $shipmentIds  id do envio no canal (Order::external_shipment_id)
     * @return array{content: string, mime: string, extension: string}
     */
    public function shippingLabels(ChannelConnection $connection, array $shipmentIds): array;
}
