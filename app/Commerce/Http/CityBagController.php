<?php

namespace App\Commerce\Http;

use App\Commerce\City\CityCatalog;
use App\Commerce\Storefront\Cart;
use App\Commerce\Storefront\PlaceOrder;
use App\Commerce\Stores\Store;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Sacola do Commerce da Cidade: junta os carrinhos das lojas da cidade e fecha tudo de uma vez. Vira um pedido por
 * loja, cada um com o Pix da própria loja (a Foxy não recebe o dinheiro). Loja só catálogo fica no WhatsApp dela.
 */
class CityBagController
{
    public function __construct(private CityCatalog $catalog, private Cart $cart, private ContextStore $contexts, private PlaceOrder $checkout) {}

    public function show(string $city): View
    {
        $stores = $this->catalog->stores($city);
        abort_if($stores->isEmpty(), 404);

        return view('storefront.city.bag', ['city' => $city, 'cityLabel' => $stores->first()->cityLabel(), 'bags' => $this->bags($stores)]);
    }

    public function place(Request $request, string $city): RedirectResponse
    {
        $stores = $this->catalog->stores($city);
        abort_if($stores->isEmpty(), 404);
        $bags = $this->bags($stores);
        if ($bags->isEmpty()) {
            return redirect()->route('commerce.city.bag', $city);
        }

        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:10', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => [Rule::requiredIf(collect((array) $request->input('delivery'))->contains(fn ($d) => $d !== 'pickup')), 'nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'delivery' => ['required', 'array'],
        ];
        $names = ['name' => 'nome', 'phone' => 'WhatsApp', 'address' => 'endereço', 'delivery' => 'entrega'];
        foreach ($bags as $bag) {
            $rules['delivery.'.$bag['store']->id] = ['required', Rule::in(array_keys($bag['store']->deliveryOptions()))];
            $names['delivery.'.$bag['store']->id] = 'entrega da '.$bag['store']->name;
        }
        $data = $request->validate($rules, [], $names);

        // Ou fecha em todas as lojas, ou em nenhuma: quem compra não fica com metade do pedido.
        $placed = DB::transaction(function () use ($bags, $data) {
            foreach ($bags as $bag) {
                if ($problem = $this->checkout->problem($bag['store'], $bag['lines'], $data['delivery'][$bag['store']->id])) {
                    throw ValidationException::withMessages(['bag' => $problem]);
                }
            }

            return $bags->map(fn (array $bag) => $this->in($bag['store'], fn () => [
                'store' => $bag['store'],
                'order' => $this->checkout->create($bag['store'], $bag['lines'], ['delivery' => $data['delivery'][$bag['store']->id], 'city' => $bag['store']->city_name] + $data, 'cidade'),
            ]));
        });

        $summary = $placed->map(function (array $p) use ($data) {
            $this->cart->clear($p['store']);
            // Pedido já gravado: e-mail que falha não pode derrubar a página do comprador.
            rescue(fn () => $this->in($p['store'], fn () => $this->checkout->notify($p['store'], $p['order'], $data['email'] ?? null)));

            return ['store' => $p['store']->name, 'number' => $p['order']->number, 'total' => $p['order']->total_cents, 'url' => PlaceOrder::url($p['store'], $p['order'])];
        })->all();
        $request->session()->put('commerce_city_orders.'.$city, $summary);

        return redirect()->route('commerce.city.orders', $city);
    }

    /** Os pedidos que esta pessoa acabou de fazer (só na sessão dela), cada um com o link do Pix. */
    public function orders(Request $request, string $city): View|RedirectResponse
    {
        $orders = $request->session()->get('commerce_city_orders.'.$city, []);

        return $orders ? view('storefront.city.orders', ['city' => $city, 'orders' => $orders]) : redirect()->route('commerce.city.show', $city);
    }

    /** @return Collection<int, array{store: Store, lines: Collection}> */
    private function bags(Collection $stores): Collection
    {
        return $stores->filter(fn (Store $s) => ! $s->isCatalog() && $this->cart->count($s) > 0)
            ->map(fn (Store $s) => ['store' => $s, 'lines' => $this->in($s, fn () => $this->cart->lines($s))])
            ->filter(fn (array $bag) => $bag['lines']->isNotEmpty())->values();
    }

    private function in(Store $store, callable $callback): mixed
    {
        return $this->contexts->run(ExecutionContext::forSystem($store->organization, 'city_bag'), $callback);
    }
}
