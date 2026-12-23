<?php

namespace App\Commerce\City;

use App\Commerce\Catalog\Product;
use App\Commerce\Catalog\Variant;
use App\Commerce\Commerce;
use App\Commerce\Inventory\StockService;
use App\Commerce\Stores\Store;
use App\Platform\Billing\Subscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Commerce da Cidade: junta as lojas de uma cidade num catálogo público. É o único ponto do Commerce que lê
 * mais de uma loja de uma vez, então tira o escopo de propósito e só devolve loja que pediu para participar,
 * foi aprovada, está publicada e em dia. Lê tudo em poucas consultas, que não crescem com o número de lojas.
 */
class CityCatalog
{
    private const STORES_ON_HOME = 12;

    private const PRODUCTS_PER_STORE = 4;

    public function __construct(private StockService $stock) {}

    /**
     * Lojas da cidade no ar, em ordem que muda todo dia (nenhuma fica sempre em primeiro). Com um lugar, as lojas
     * dentro do raio, da mais perto para a mais longe, mesmo que sejam da cidade vizinha.
     *
     * @return Collection<int, Store>
     */
    public function stores(?string $city = null, ?Place $place = null): Collection
    {
        if (! $place) {
            $day = now('America/Sao_Paulo')->toDateString();

            return $this->open(fn ($q) => $q->when($city, fn ($q) => $q->where('city_slug', $city)))->sortBy(fn (Store $s) => crc32($day.$s->id))->values();
        }
        [$latitudes, $longitudes] = $place->box();

        return $this->open(fn ($q) => $q->where('city_slug', $city === Commerce::DEMO_CITY ? '=' : '!=', Commerce::DEMO_CITY)->whereBetween('latitude', $latitudes)->whereBetween('longitude', $longitudes))
            ->each(fn (Store $s) => $s->distanceKm = $place->distanceTo($s))
            ->filter(fn (Store $s) => $s->distanceKm <= $place->km)->sortBy('distanceKm')->values();
    }

    /** Lojas em que a pessoa tem algo na sacola, da cidade ou de perto. A demonstração nunca se mistura com loja de verdade. */
    public function storesInBag(array $ids, string $city): Collection
    {
        return $ids ? $this->open(fn ($q) => $q->whereIn('id', $ids)->where('city_slug', $city === Commerce::DEMO_CITY ? '=' : '!=', Commerce::DEMO_CITY))->sortBy('name')->values() : collect();
    }

    /** Cidade da loja mais próxima, até o maior raio. */
    public function nearestCity(Place $place): ?string
    {
        return $this->stores(null, new Place($place->latitude, $place->longitude, max(Place::RADIUS)))->first()?->city_slug;
    }

    /** Para onde o comprador volta: a última cidade que ele viu (a loja pode ser da cidade vizinha). */
    public static function returnCity(Store $store): string
    {
        $last = session('commerce_city');

        return $last && ($last === Commerce::DEMO_CITY) === ($store->city_slug === Commerce::DEMO_CITY) ? $last : (string) $store->city_slug;
    }

    /** @return Collection<string, array{name: string, count: int}> cidades que têm loja no ar */
    public function cities(): Collection
    {
        return $this->stores()->where('city_slug', '!=', Commerce::DEMO_CITY)->groupBy('city_slug')
            ->map(fn (Collection $stores) => ['name' => $stores->first()->cityLabel(), 'count' => $stores->count()])
            ->sortBy('name');
    }

    /** Lojas que combinam com a busca: pelo nome ou pelo que vendem ("sapato" mostra as lojas de calçados). */
    public function matching(Collection $stores, string $term): Collection
    {
        $words = SearchText::words($term);

        return $words ? $stores->filter(fn (Store $s) => collect($words)->every(
            fn ($w) => SearchText::has(SearchText::normalize($s->name), $w) || in_array($s->segment, SearchText::segments($w), true)
        ))->values() : $stores;
    }

    /** Nenhum produto achado: lojas do tipo que costuma ter ("cimento" → material de construção), para perguntar a elas. */
    public function mayHave(Collection $stores, string $term): Collection
    {
        $segments = collect(SearchText::words($term))->flatMap(fn ($w) => [...SearchText::segments($w), ...SearchText::segments($w, 'may_have')]);

        return $stores->whereIn('segment', $segments->all())->values();
    }

    /** Novidades: poucas peças de cada loja, intercaladas, para loja grande não esconder loja pequena. */
    public function highlights(Collection $stores): Collection
    {
        $stores = $stores->take(self::STORES_ON_HOME);
        $ranked = $this->query($stores->pluck('organization_id')->all())->select('id')
            ->selectRaw('row_number() over (partition by organization_id order by created_at desc, id desc) as turn');
        $turns = DB::query()->fromSub($ranked, 'ranked')->where('turn', '<=', self::PRODUCTS_PER_STORE)->pluck('turn', 'id');
        $order = $stores->pluck('organization_id')->flip();
        $products = Product::withoutGlobalScopes()->whereIn('id', $turns->keys())->get()
            ->sortBy(fn (Product $p) => [(int) $turns[$p->id], $order[$p->organization_id]])->values();

        return $this->tiles($products, $stores);
    }

    /** Busca em todas as lojas: sem acento, palavras em qualquer ordem, plural ou singular, e número do tamanho ("sapato 38"). */
    public function search(Collection $stores, string $term, bool $cheapest = false, ?int $maxCents = null, bool $nearest = false): LengthAwarePaginator
    {
        $words = SearchText::words($term);
        $query = $this->query($stores->pluck('organization_id')->all(), $maxCents);
        foreach ($words as $word) {
            $bySegment = $stores->whereIn('segment', SearchText::segments($word))->pluck('organization_id')->all();
            $query->where(fn ($q) => $this->named($q, $word)
                ->when($bySegment, fn ($q) => $q->orWhereIn('organization_id', $bySegment))
                ->when(ctype_digit($word) || strlen($word) <= 2, fn ($q) => $q->orWhereHas('variants', fn ($v) => $this->sellable($v->withoutGlobalScopes())
                    ->whereRaw('lower(cast(commerce_variants.options as text)) like ?', ['%"'.$word.'"%']))));
        }
        if ($cheapest) {
            $query->orderBy(Variant::withoutGlobalScopes()->selectRaw('min(price_cents)')->whereColumn('commerce_variants.product_id', 'commerce_products.id')->where(fn ($q) => $this->sellable($q)));
        } else {
            // Quem tem a palavra no nome vem antes de quem só é de uma loja do tipo.
            foreach ($words as $word) {
                $query->orderByRaw("case when search_text like ? or search_text like ? then 0 else 1 end", [$word.'%', '% '.$word.'%']);
            }
            if ($nearest && $stores->isNotEmpty()) {
                $ids = $stores->pluck('organization_id')->all();
                $query->orderByRaw('case organization_id '.implode(' ', array_map(fn (int $i) => "when ? then {$i}", array_keys($ids))).' end', $ids);
            }
        }
        $page = $query->orderBy('name')->orderBy('id')->paginate(24)->withQueryString();

        return $page->setCollection($this->tiles($page->getCollection(), $stores));
    }

    private function open(callable $filter): Collection
    {
        $stores = Store::withoutGlobalScopes()
            ->with(['organization.integration', 'logo' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('city_status', 'approved')->whereNotNull('published_at')->whereNotNull('city_slug')
            ->tap($filter)->get();
        $subscriptions = Subscription::where('product', Commerce::SLUG)->whereIn('organization_id', $stores->pluck('organization_id'))->get()->keyBy('organization_id');

        return $stores->filter(fn (Store $s) => $s->organization?->status !== 'suspended' && $subscriptions->get($s->organization_id)?->access() === Subscription::FULL)->values();
    }

    private function named(Builder $query, string $word): Builder
    {
        return $query->where('search_text', 'like', $word.'%')->orWhere('search_text', 'like', '% '.$word.'%');
    }

    /** Produtos ativos com alguma opção disponível (kit depende das peças: confere depois, ao montar). */
    private function query(array $organizationIds, ?int $maxCents = null): Builder
    {
        return Product::withoutGlobalScopes()->whereIn('organization_id', $organizationIds)->where('status', 'active')
            ->whereHas('variants', fn ($q) => $this->sellable($q->withoutGlobalScopes())
                ->when($maxCents, fn ($q, $max) => $q->where('commerce_variants.price_cents', '<=', $max)));
    }

    private function sellable(Builder $variants): Builder
    {
        return $variants->where('commerce_variants.status', 'active')->where(
            fn ($q) => $q->where('commerce_variants.is_kit', true)->orWhereExists(
                fn ($s) => $s->from('commerce_stock_levels')->whereColumn('commerce_stock_levels.variant_id', 'commerce_variants.id')
                    ->whereColumn('commerce_stock_levels.on_hand', '>', 'commerce_stock_levels.reserved')
            )
        );
    }

    /** @return Collection<int, array{product: Product, store: Store, image: ?string, price: int, from: bool, sold_out: bool}> */
    private function tiles(Collection $products, Collection $stores): Collection
    {
        $stores = $stores->keyBy('organization_id');
        $products = EloquentCollection::make($products->all())->load([
            'images' => fn ($q) => $q->withoutGlobalScopes(),
            'images.file' => fn ($q) => $q->withoutGlobalScopes(),
            'variants' => fn ($q) => $q->withoutGlobalScopes()->where('status', 'active'),
        ]);
        $available = $this->stock->availability($products->flatMap->variants, manyStores: true);

        return $products->map(function (Product $product) use ($stores, $available) {
            $inStock = $product->variants->filter(fn ($v) => ($available[$v->id] ?? 0) > 0);
            $prices = ($inStock->isEmpty() ? $product->variants : $inStock)->pluck('price_cents');

            return [
                'product' => $product, 'store' => $stores[$product->organization_id], 'image' => $product->images->first()?->file?->url(),
                'price' => (int) $prices->min(), 'from' => $prices->min() !== $prices->max(), 'sold_out' => $inStock->isEmpty(),
            ];
        })->toBase()->values();
    }
}
