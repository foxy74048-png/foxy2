<?php

namespace App\Commerce\Channels;

use App\Commerce\Billing\Plans;
use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\Product;
use App\Commerce\Catalog\Variant;
use App\Commerce\Inventory\StockLevel;
use App\Commerce\Inventory\StockService;
use App\Platform\Audit\Audit;
use App\Platform\Context\ExecutionContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Traz os anúncios que o lojista já tem no canal (docs/09, seção 14). Anúncio cujas variações têm SKU que o
 * Foxy conhece (todas do mesmo produto) é ligado na hora; os outros ficam em "Para ligar" (ListingImport),
 * onde se liga a um produto, se cria o produto a partir do anúncio ou se ignora.
 *
 * Estoque ao ligar ($stockSource): "foxy" = o saldo do Foxy vale e vai para o canal; "canal" = o Foxy faz uma
 * contagem para ficar igual ao que está no ar (bom na primeira vez, quando o Foxy ainda não tem estoque).
 * Anúncio no Full nunca mexe no estoque da loja.
 */
class ListingImporter
{
    public const MAX_PAGES = 100;

    public function __construct(private StockService $stock, private CatalogService $catalog) {}

    /** @return array{linked: int, pending: int, skipped: int} */
    public function run(ChannelConnection $connection, string $stockSource): array
    {
        $connector = Channels::connector($connection->channel);
        if (! $connector instanceof ImportsListings) {
            throw new ChannelError('O '.$connection->label().' ainda não permite trazer os anúncios.');
        }

        $result = ['linked' => 0, 'pending' => 0, 'skipped' => 0];
        $cursor = null;
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $batch = $connector->listListings($connection, $cursor);
            foreach ($batch['items'] as $item) {
                $result[$this->take($connection, $item, $stockSource)]++;
            }
            if (! ($cursor = $batch['next'])) {
                break;
            }
        }

        $connection->update(['settings' => array_merge($connection->settings ?? [], ['listing_import' => $result + ['at' => now()->toIso8601String()]])]);
        Audit::record('commerce.listing.imported', subject: $connection, metadata: $result);

        return $result;
    }

    /** @return 'linked'|'pending'|'skipped' */
    private function take(ChannelConnection $connection, ExternalListing $item, string $stockSource): string
    {
        if ($item->status === 'closed' || Listing::where('connection_id', $connection->id)->where('external_id', $item->externalId)->exists()) {
            return 'skipped';
        }

        $pairs = $this->matchBySku($item);
        if ($pairs !== null) {
            $this->link($connection, $item, $pairs, $stockSource);
            ListingImport::where('connection_id', $connection->id)->where('external_id', $item->externalId)->update(['state' => 'linked']);

            return 'linked';
        }

        $import = ListingImport::firstOrNew(['connection_id' => $connection->id, 'external_id' => $item->externalId]);
        if ($import->state === 'ignored') {
            return 'skipped';
        }
        $import->fill([
            'title' => mb_substr($item->title, 0, 255), 'price_cents' => $item->priceCents, 'channel_status' => $item->status,
            'fulfillment' => $item->fulfillment, 'permalink' => $item->permalink, 'category' => $item->category,
            'variations' => $item->variations, 'state' => 'pending',
        ])->save();

        return 'pending';
    }

    /**
     * Todas as variações com SKU conhecido e do mesmo produto → [índice da variação => Variant]; senão null.
     *
     * @return array<int, Variant>|null
     */
    private function matchBySku(ExternalListing $item): ?array
    {
        $pairs = [];
        foreach ($item->variations as $i => $variation) {
            $sku = Str::upper(trim((string) ($variation['sku'] ?? '')));
            $variant = $sku !== '' ? Variant::where('sku', $sku)->first() : null;
            if (! $variant) {
                return null;
            }
            $pairs[$i] = $variant;
        }

        return $pairs && collect($pairs)->pluck('product_id')->unique()->count() === 1 && collect($pairs)->pluck('id')->duplicates()->isEmpty() ? $pairs : null;
    }

    /**
     * Liga o anúncio pendente a um produto: cada variação do canal acha a variante pelo SKU ou pelos valores
     * (P / Azul); produto com uma variante só serve para anúncio sem variação.
     */
    public function linkToProduct(ListingImport $import, Product $product, string $stockSource): Listing
    {
        $variants = $product->variants()->where('status', 'active')->with('product')->get();
        $item = $import->toExternal();
        $pairs = [];
        $missing = [];
        foreach ($item->variations as $i => $variation) {
            $sku = Str::upper(trim((string) ($variation['sku'] ?? '')));
            $values = self::valuesKey($variation['options'] ?? []);
            $found = $variants->first(fn (Variant $v) => $sku !== '' && $v->sku === $sku)
                ?? ($values !== '' ? $variants->first(fn (Variant $v) => self::valuesKey($v->options ?? []) === $values) : null)
                ?? (count($item->variations) === 1 && $variants->count() === 1 ? $variants->first() : null);
            $found ? $pairs[$i] = $found : $missing[] = self::variationLabel($variation);
        }

        if ($missing) {
            throw ValidationException::withMessages(['product_id' => 'Estas variações do anúncio não têm igual em "'.$product->name.'": '.implode(', ', $missing).'. Acrescente na grade do produto (ou crie o produto a partir do anúncio).']);
        }
        if (collect($pairs)->pluck('id')->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['product_id' => 'Duas variações do anúncio caíram na mesma variante do produto.']);
        }

        return DB::transaction(function () use ($import, $item, $pairs, $stockSource) {
            $listing = $this->link($import->connection, $item, $pairs, $stockSource);
            $import->update(['state' => 'linked']);

            return $listing;
        });
    }

    /**
     * Cria o produto com o título, o preço e a grade do anúncio (SKU do canal quando houver), com o estoque que
     * está no ar, e liga.
     */
    public function createProduct(ListingImport $import): Listing
    {
        $limit = Plans::limit(ExecutionContext::current()->organization, 'products');
        if ($limit !== null && Product::where('status', '!=', 'archived')->count() >= $limit) {
            throw ValidationException::withMessages(['product_id' => "O seu plano permite até {$limit} produtos ativos. Arquive produtos parados ou mude de plano em Assinatura."]);
        }

        $item = $import->toExternal();
        $names = collect($item->variations)->flatMap(fn ($v) => array_keys($v['options'] ?? []))->unique()->values()->take(CatalogService::MAX_AXES)->all();
        $values = array_map(fn ($name) => collect($item->variations)->map(fn ($v) => $v['options'][$name] ?? null)->filter()->unique()->values()->all(), $names);
        if ($names !== [] && collect($values)->contains(fn ($list) => $list === [])) {
            $names = $values = [];
        }

        return DB::transaction(function () use ($import, $item, $names, $values) {
            $product = $this->catalog->create(['name' => mb_substr($item->title, 0, 255), 'price_cents' => max(1, $item->priceCents), 'sku' => self::skuBase($item->title)], $names, $values);
            $variants = $product->variants()->with('product')->get();

            $pairs = [];
            foreach ($item->variations as $i => $variation) {
                $variant = $names === [] ? $variants->first() : $variants->first(fn (Variant $v) => self::valuesKey($v->options ?? []) === self::valuesKey($variation['options'] ?? []));
                if (! $variant || in_array($variant->id, array_map(fn ($v) => $v->id, $pairs), true)) {
                    throw ValidationException::withMessages(['product_id' => 'Não deu para montar a grade a partir deste anúncio. Crie o produto em Produtos e use "Ligar".']);
                }
                $sku = Str::upper(trim((string) ($variation['sku'] ?? '')));
                if ($sku !== '' && preg_match('/^[A-Z0-9._-]{1,55}$/', $sku) && ! Variant::where('sku', $sku)->exists()) {
                    $variant->update(['sku' => $sku]);
                }
                $pairs[$i] = $variant;
            }
            // Combinações que o anúncio não tem ficam inativas (como na importação de planilha).
            $variants->each(fn (Variant $v) => in_array($v->id, array_map(fn ($p) => $p->id, $pairs), true) || $v->update(['status' => 'inactive']));

            $listing = $this->link($import->connection, $item, $pairs, 'canal');
            $import->update(['state' => 'linked']);

            return $listing;
        });
    }

    /** @param  array<int, Variant>  $pairs */
    private function link(ChannelConnection $connection, ExternalListing $item, array $pairs, string $stockSource): Listing
    {
        return DB::transaction(function () use ($connection, $item, $pairs, $stockSource) {
            $first = reset($pairs);
            $listing = Listing::create([
                'connection_id' => $connection->id, 'product_id' => $first->product_id, 'external_id' => $item->externalId,
                'title' => mb_substr($item->title, 0, 255), 'price_cents' => $item->priceCents, 'external_category' => $item->category,
                'status' => $item->status === 'paused' ? 'paused' : 'active', 'fulfillment' => $item->fulfillment, 'permalink' => $item->permalink,
                'synced_at' => now(),
            ]);

            foreach ($pairs as $i => $variant) {
                $quantity = max(0, (int) ($item->variations[$i]['quantity'] ?? 0));
                ListingVariant::create([
                    'listing_id' => $listing->id, 'variant_id' => $variant->id, 'external_variation_id' => $item->variations[$i]['id'] ?? null,
                    'pushed_quantity' => $quantity, 'channel_quantity' => $quantity,
                ]);
                if ($stockSource === 'canal' && ! $listing->isFull() && ! $variant->is_kit) {
                    $reserved = (int) StockLevel::where('variant_id', $variant->id)->value('reserved');
                    $this->stock->count($variant, $quantity + $reserved, 'igualado ao anúncio do '.$connection->label());
                }
            }
            Audit::record('commerce.listing.linked', subject: $listing, metadata: ['external_id' => $item->externalId, 'stock' => $stockSource]);

            if ($stockSource === 'foxy' && ! $listing->isFull()) {
                DB::afterCommit(fn () => PushListingStock::dispatch($listing->organization_id, $listing->id));
            }

            return $listing;
        });
    }

    /** Valores da variação sem acento e sem ordem ("Azul", "P" = "p", "azul"). */
    public static function valuesKey(array $options): string
    {
        return collect($options)->map(fn ($v) => Str::lower(Str::ascii(trim((string) $v))))->filter()->sort()->implode('|');
    }

    public static function variationLabel(array $variation): string
    {
        $label = implode(' / ', array_values($variation['options'] ?? []));

        return trim($label.(filled($variation['sku'] ?? null) ? ' ('.$variation['sku'].')' : '')) ?: 'sem variação';
    }

    private static function skuBase(string $title): string
    {
        return Str::upper(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii(collect(explode(' ', $title))->take(2)->implode(''))), 8, '')) ?: 'ANUNCIO';
    }
}
