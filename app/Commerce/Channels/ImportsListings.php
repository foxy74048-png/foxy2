<?php

namespace App\Commerce\Channels;

/**
 * Canal que lista os anúncios que o lojista já tem e lê o saldo que está no ar (opcional no conector).
 */
interface ImportsListings
{
    /**
     * Uma página dos anúncios da conta. $cursor null = primeira página; next null = acabou.
     *
     * @return array{items: ExternalListing[], next: ?string}
     */
    public function listListings(ChannelConnection $connection, ?string $cursor): array;

    /**
     * Quantidade que está no ar agora, por variação (ou pelo id do anúncio quando não tem variação).
     *
     * @return array<string, int>
     */
    public function channelStock(ChannelConnection $connection, Listing $listing): array;
}
