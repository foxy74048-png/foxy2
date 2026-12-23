<?php

namespace App\Commerce\Http;

use App\Commerce\City\CityCatalog;
use App\Commerce\City\Review;
use App\Commerce\Storefront\Cart;
use App\Commerce\Stores\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Commerce da Cidade (público, só leitura): várias lojas da mesma cidade num catálogo. O pedido é fechado na
 * página da loja ou na sacola da cidade (CityBagController), sempre com o Pix ou o WhatsApp de cada loja.
 */
class CityController
{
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
        return view('storefront.city.merchants', ['contact' => preg_replace('/\D/', '', (string) config('commerce.contact_whatsapp'))]);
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
        ]);
        $term = trim($filters['q'] ?? '');
        $stores = $all
            ->when($filters['segmento'] ?? null, fn ($c, $s) => $c->where('segment', $s))
            ->when(! empty($filters['hoje']), fn ($c) => $c->filter(fn (Store $s) => $s->deliversToday()))
            ->values();

        return view('storefront.city.show', [
            'city' => $city,
            'bagCount' => $all->reject(fn (Store $s) => $s->isCatalog())->sum(fn (Store $s) => $this->cart->count($s)),
            'scores' => Review::scores($all->pluck('organization_id')),
            'cityLabel' => $all->first()->cityLabel(),
            'filters' => ['q' => $term, 'segmento' => $filters['segmento'] ?? null, 'hoje' => ! empty($filters['hoje'])],
            'segments' => array_intersect_key(config('commerce.segments'), $all->pluck('segment')->flip()->all()),
            'stores' => $term === '' ? $stores : $stores->filter(fn (Store $s) => Str::contains(Str::ascii($s->name), Str::ascii($term), true))->values(),
            'tiles' => $term === '' ? $this->catalog->highlights($stores) : $this->catalog->search($stores, $term),
        ]);
    }
}
