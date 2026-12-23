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

        return view('storefront.city.bag', ['city' => $city, 'cityLabel' => $stores->first()->cityLabel(), 'bags' => $this->bags($city), 'buyer' => session('commerce_buyer', [])]);
    }

    public function place(Request $request, string $city): RedirectResponse
    {
        $stores = $this->catalog->stores($city);
        abort_if($stores->isEmpty(), 404);
        $bags = $this->bags($city);
        if ($bags->isEmpty()) {
            return redirect()->route($request->session()->has('commerce_city_orders.'.$city) ? 'commerce.city.orders' : 'commerce.city.bag', $city);
        }

        if ($this->applyQuantities($request, $bags)) {
            return redirect()->route('commerce.city.bag', $city)->withInput()->with('status', 'Atualizamos as quantidades. Confira o total e finalize.');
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

        // Só nesta visita, para não digitar tudo de novo na próxima compra.
        $request->session()->put('commerce_buyer', array_intersect_key($data, array_flip(['name', 'phone', 'email', 'address'])));
        $buyerCity = $stores->first()->city_name;

        // Ou fecha em todas as lojas, ou em nenhuma: quem compra não fica com metade do pedido.
        $placed = DB::transaction(function () use ($bags, $data, $buyerCity) {
            foreach ($bags as $bag) {
                if ($problem = $this->checkout->problem($bag['store'], $bag['lines'], $data['delivery'][$bag['store']->id])) {
                    throw ValidationException::withMessages(['bag' => $problem]);
                }
            }

            return $bags->map(fn (array $bag) => $this->in($bag['store'], fn () => [
                'store' => $bag['store'],
                'order' => $this->checkout->create($bag['store'], $bag['lines'], ['delivery' => $data['delivery'][$bag['store']->id], 'city' => $buyerCity] + $data, 'cidade'),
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

    /** Muda quantidades (zero tira da sacola) sem perder o que a pessoa já preencheu. */
    public function update(Request $request, string $city): RedirectResponse
    {
        $this->applyQuantities($request, $this->bags($city));

        return redirect()->route('commerce.city.bag', $city)->withInput();
    }

    /** Só mexe no que já está na sacola. Diz se algo mudou. */
    private function applyQuantities(Request $request, Collection $bags): bool
    {
        $items = $request->validate(['items' => ['nullable', 'array', 'max:200'], 'items.*' => ['required', 'integer', 'min:0', 'max:99'], 'remove' => ['nullable', 'string', 'max:30']], [], ['items.*' => 'quantidade']);
        $changed = false;
        foreach ($bags as $bag) {
            foreach ($bag['lines'] as $line) {
                $id = $line['variant']->id;
                $quantity = ($items['remove'] ?? null) === $id ? 0 : (int) ($items['items'][$id] ?? $line['quantity']);
                if ($quantity !== $line['quantity']) {
                    $this->cart->put($bag['store'], $id, $quantity);
                    $changed = true;
                }
            }
        }

        return $changed;
    }

    /** Os pedidos que esta pessoa acabou de fazer (só na sessão dela), cada um com o link do Pix. */
    public function orders(Request $request, string $city): View|RedirectResponse
    {
        $orders = $request->session()->get('commerce_city_orders.'.$city, []);

        return $orders ? view('storefront.city.orders', ['city' => $city, 'orders' => $orders]) : redirect()->route('commerce.city.show', $city);
    }

    /** @return Collection<int, array{store: Store, lines: Collection}> */
    private function bags(string $city): Collection
    {
        return $this->catalog->storesInBag($this->cart->storeIds(), $city)->filter(fn (Store $s) => ! $s->isCatalog() && $this->cart->count($s) > 0)
            ->map(fn (Store $s) => ['store' => $s, 'lines' => $this->in($s, fn () => $this->cart->lines($s))])
            ->filter(fn (array $bag) => $bag['lines']->isNotEmpty())->values();
    }

    private function in(Store $store, callable $callback): mixed
    {
        return $this->contexts->run(ExecutionContext::forSystem($store->organization, 'city_bag'), $callback);
    }
}
