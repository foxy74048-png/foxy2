<?php

namespace App\Commerce\City;

use App\Commerce\Catalog\Product;
use App\Commerce\Commerce;
use App\Commerce\Inventory\StockService;
use App\Commerce\Stores\Store;
use App\Platform\Billing\Subscription;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Commerce da Cidade: junta as lojas de uma cidade num catálogo público. É o único ponto do Commerce que lê
 * mais de uma loja de uma vez, então tira o escopo de propósito e só devolve loja que pediu para participar,
 * foi aprovada, está publicada e em dia. Fotos e estoque são lidos dentro do contexto de cada loja.
 */
class CityCatalog
{
    private const STORES_ON_HOME = 12;

    private const PRODUCTS_PER_STORE = 4;

    public function __construct(private ContextStore $contexts, private StockService $stock) {}

    /** @return Collection<int, Store> lojas no ar, em ordem que muda todo dia (nenhuma fica sempre em primeiro) */
    public function stores(?string $city = null): Collection
    {
        $stores = Store::withoutGlobalScopes()
            ->with(['organization.integration', 'logo' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('city_status', 'approved')->whereNotNull('published_at')->whereNotNull('city_slug')
            ->when($city, fn ($q) => $q->where('city_slug', $city))
            ->get();
        $subscriptions = Subscription::where('product', Commerce::SLUG)->whereIn('organization_id', $stores->pluck('organization_id'))->get()->keyBy('organization_id');
        $day = now('America/Sao_Paulo')->toDateString();

        return $stores
            ->filter(fn (Store $s) => $s->organization?->status !== 'suspended' && $subscriptions->get($s->organization_id)?->access() === Subscription::FULL)
            ->sortBy(fn (Store $s) => crc32($day.$s->id))->values();
    }

    /** @return Collection<string, array{name: string, count: int}> cidades que têm loja no ar */
    public function cities(): Collection
    {
        return $this->stores()->groupBy('city_slug')
            ->map(fn (Collection $stores) => ['name' => $stores->first()->cityLabel(), 'count' => $stores->count()])
            ->sortBy('name');
    }

    /** Novidades: poucas peças de cada loja, intercaladas, para loja grande não esconder loja pequena. */
    public function highlights(Collection $stores): Collection
    {
        $products = $stores->take(self::STORES_ON_HOME)->flatMap(
            fn (Store $s) => $this->query([$s->organization_id])->latest()->limit(self::PRODUCTS_PER_STORE)->get()
                ->values()->map(fn (Product $p, int $i) => ['turn' => $i, 'product' => $p])
        )->sortBy('turn')->pluck('product')->values();

        return $this->tiles($products, $stores);
    }

    public function search(Collection $stores, string $term): LengthAwarePaginator
    {
        $page = $this->query($stores->pluck('organization_id')->all())
            ->whereLike('name', '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%')
            ->orderBy('name')->orderBy('id')->paginate(24)->withQueryString();

        return $page->setCollection($this->tiles($page->getCollection(), $stores));
    }

    /** Produtos ativos com alguma opção disponível (kit depende das peças: confere depois, ao montar). */
    private function query(array $organizationIds): Builder
    {
        return Product::withoutGlobalScopes()->whereIn('organization_id', $organizationIds)->where('status', 'active')
            ->whereHas('variants', fn ($q) => $q->withoutGlobalScopes()->where('commerce_variants.status', 'active')->where(
                fn ($q) => $q->where('commerce_variants.is_kit', true)->orWhereExists(
                    fn ($s) => $s->from('commerce_stock_levels')->whereColumn('commerce_stock_levels.variant_id', 'commerce_variants.id')
                        ->whereColumn('commerce_stock_levels.on_hand', '>', 'commerce_stock_levels.reserved')
                )
            ));
    }

    /** @return Collection<int, array{product: Product, store: Store, image: ?string, price: int, from: bool, sold_out: bool}> */
    private function tiles(Collection $products, Collection $stores): Collection
    {
        $stores = $stores->keyBy('organization_id');
        $tiles = [];
        foreach ($products->groupBy('organization_id') as $organizationId => $group) {
            $store = $stores[$organizationId];
            $this->contexts->run(ExecutionContext::forSystem($store->organization, 'city_catalog'), function () use ($group, $store, &$tiles) {
                $group = Product::with(['images.file', 'variants' => fn ($q) => $q->where('status', 'active')])->findMany($group->pluck('id'));
                $available = $this->stock->availability($group->flatMap->variants);
                foreach ($group as $product) {
                    $inStock = $product->variants->filter(fn ($v) => ($available[$v->id] ?? 0) > 0);
                    $prices = ($inStock->isEmpty() ? $product->variants : $inStock)->pluck('price_cents');
                    $tiles[$product->id] = [
                        'product' => $product, 'store' => $store, 'image' => $product->images->first()?->file?->url(),
                        'price' => (int) $prices->min(), 'from' => $prices->min() !== $prices->max(), 'sold_out' => $inStock->isEmpty(),
                    ];
                }
            });
        }

        return $products->map(fn (Product $p) => $tiles[$p->id] ?? null)->filter()->values();
    }
}
