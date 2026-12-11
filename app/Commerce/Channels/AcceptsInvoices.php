<?php

namespace App\Commerce\Channels;

use App\Commerce\Orders\Order;

/**
 * Canal que recebe a nota emitida pelo lojista (o marketplace libera o envio e mostra a nota ao comprador).
 * Opcional no conector.
 */
interface AcceptsInvoices
{
    /** Envia o XML autorizado da nota do pedido. Erro do canal: ChannelError. */
    public function uploadInvoice(ChannelConnection $connection, Order $order, string $xml): void;
}
