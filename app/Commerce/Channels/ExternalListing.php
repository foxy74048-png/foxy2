<?php

namespace App\Commerce\Channels;

/**
 * Anúncio que já existe no canal (criado lá, antes do Foxy), para trazer e ligar aos produtos.
 */
final readonly class ExternalListing
{
    /**
     * @param  string  $status  active | paused | closed
     * @param  ?string  $fulfillment  "full" quando o estoque fica no armazém do canal
     * @param  array<int, array{id: ?string, sku: ?string, quantity: int, options: array<string, string>}>  $variations
     *     sem variações no canal = uma linha com id null
     */
    public function __construct(
        public string $externalId,
        public string $title,
        public int $priceCents,
        public string $status,
        public array $variations,
        public ?string $permalink = null,
        public ?string $fulfillment = null,
        public ?string $category = null,
    ) {}
}
