<?php

namespace App\Commerce\Http;

use App\Commerce\Catalog\Money;
use App\Commerce\City\CityCatalog;
use App\Commerce\City\Place;
use App\Commerce\City\Review;
use App\Commerce\Storefront\Cart;
use App\Commerce\Stores\Store;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Commerce da Cidade (público, só leitura): várias lojas da mesma cidade num catálogo. O pedido é fechado na
 * página da loja ou na sacola da cidade (CityBagController), sempre com o Pix ou o WhatsApp de cada loja.
 */
class CityController
{
    /** Lojas mostradas antes do "Ver todas as lojas". */
    private const SHOPS = 24;

    public function __construct(private CityCatalog $catalog, private Cart $cart) {}

    public function index(): View
    {
        $cities = $this->catalog->cities();

        return view('storefront.city.index', ['cities' => $cities, 'opening' => array_diff_key(config('commerce.cities_opening'), $cities->all())]);
    }

    /** Quem vende, pagamento, desistência e o que fazer se der problema. */
    public function how(): View
    {
        return view('storefront.city.how');
    }

    /** Página para o lojista: por que entrar e como funciona. */
    public function merchants(): View
    {
        return view('storefront.city.merchants', ['contact' => self::contact()]);
    }

    /** Aviso de privacidade (LGPD) da Foxy. O de cada loja fica na página dela. */
    public function privacy(): View
    {
        return view('storefront.city.privacy', ['contact' => self::contact()]);
    }

    private static function contact(): string
    {
        return preg_replace('/\D/', '', (string) config('commerce.contact_whatsapp'));
    }

    public function show(Request $request, string $city): View
    {
        $all = $this->catalog->stores($city);
        if ($all->isEmpty()) {
            $opening = config('commerce.cities_opening')[$city] ?? abort(404);

            return view('storefront.city.soon', ['cityLabel' => $opening]);
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'segmento' => ['nullable', Rule::in(array_keys(config('commerce.segments')))],
            'hoje' => ['nullable', 'boolean'],
            'ate' => ['nullable', 'string', 'max:12'],
            'ordem' => ['nullable', Rule::in(['preco'])],
            'lojas' => ['nullable', 'boolean'],
        ]);
        $max = Money::toCents($filters['ate'] ?? null);
        $max = $max > 0 ? $max : null;
        $cheapest = ! empty($filters['ordem']);
        $term = trim($filters['q'] ?? '');
        $request->session()->put('commerce_city', $city);
        $place = Place::current($request);
        $pool = $place ? $this->catalog->stores($city, $place) : $all;
        $stores = $pool
            ->when($filters['segmento'] ?? null, fn ($c, $s) => $c->where('segment', $s))
            ->when(! empty($filters['hoje']), fn ($c) => $c->filter(fn (Store $s) => $s->deliversToday()))
            ->values();

        $browsing = $term !== '' || $max || $cheapest;
        $tiles = $browsing ? $this->catalog->search($stores, $term, $cheapest, $max, (bool) $place) : $this->catalog->highlights($stores);

        $shops = $this->catalog->matching($stores, $term);

        return view('storefront.city.show', [
            'place' => $place,
            'unplaced' => $place ? $all->whereNull('latitude')->count() : 0,
            'mayHave' => $term !== '' && $tiles->isEmpty() && $shops->isEmpty() ? $this->catalog->mayHave($stores, $term)->take(6) : collect(),
            'shopCount' => $shops->count(),
            'browsing' => $browsing,
            // Fotos de produto no cartão de cada loja (só na página inicial da cidade).
            'photos' => $browsing ? collect() : $tiles->filter(fn (array $t) => $t['image'])->groupBy(fn (array $t) => $t['store']->id)->map(fn ($g) => $g->take(3)),
            'city' => $city,
            'bagCount' => $this->catalog->storesInBag($this->cart->storeIds(), $city)->reject(fn (Store $s) => $s->isCatalog())->sum(fn (Store $s) => $this->cart->count($s)),
            'scores' => Review::scores($pool->pluck('organization_id')),
            'cityLabel' => $all->first()->cityLabel(),
            'filters' => ['q' => $term, 'segmento' => $filters['segmento'] ?? null, 'hoje' => ! empty($filters['hoje']), 'ate' => $max ? Money::input($max) : null, 'ordem' => $cheapest ? 'preco' : null],
            'segments' => array_intersect_key(config('commerce.segments'), $pool->pluck('segment')->filter()->flip()->all()),
            'stores' => empty($filters['lojas']) ? $shops->take(self::SHOPS) : $shops,
            'tiles' => $tiles,
        ]);
    }
}
