<?php

namespace App\Commerce\Http;

use App\Commerce\City\CityCatalog;
use App\Commerce\City\Courier;
use App\Commerce\Commerce;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Parte pública dos entregadores: cadastro, edição pelo link assinado e lista para o morador que precisa de frete. */
class CourierController
{
    public function __construct(private CityCatalog $catalog) {}

    public function create(): View
    {
        return view('storefront.city.courier', ['courier' => new Courier, 'cities' => $this->cities(), 'action' => route('commerce.city.courier.store'), 'deleteUrl' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $courier = Courier::create($this->validated($request) + ['accepted_terms_at' => now()]);

        return redirect()->to($courier->editUrl())->with('status', 'Cadastro recebido! A Foxy vai conferir. Guarde o endereço desta página: é por ele que você muda ou apaga o cadastro.');
    }

    public function edit(Courier $courier): View
    {
        return view('storefront.city.courier', [
            'courier' => $courier, 'cities' => [$courier->city_slug => $this->cityName($courier->city_slug)] + $this->cities(),
            'action' => URL::signedRoute('commerce.city.courier.update', ['courier' => $courier->id]),
            'deleteUrl' => URL::signedRoute('commerce.city.courier.destroy', ['courier' => $courier->id]),
        ]);
    }

    public function update(Request $request, Courier $courier): RedirectResponse
    {
        $courier->fill($this->validated($request, $courier));
        // Mudou quem é, onde atende ou com o que trabalha (ou corrigiu depois da recusa): a Foxy confere de novo.
        if ($courier->status === 'refused' || $courier->isDirty(['kind', 'name', 'document', 'city_slug', 'vehicles', 'whatsapp'])) {
            $courier->fill(['status' => 'pending', 'note' => null]);
        }
        $courier->save();

        return redirect()->to($courier->editUrl())->with('status', $courier->status === 'pending' ? 'Salvo. A Foxy vai conferir os dados.' : 'Salvo.');
    }

    public function destroy(Courier $courier): RedirectResponse
    {
        $courier->delete();

        return redirect()->route('commerce.city.index')->with('status', 'Cadastro de entregador apagado.');
    }

    /** Morador que precisa de frete ou entrega: só quem aceitou aparecer para o público. */
    public function index(Request $request, string $city): View
    {
        abort_unless(array_key_exists($city, $this->cities()) || ($city === Commerce::DEMO_CITY && $this->catalog->stores($city)->isNotEmpty()), 404);
        $filters = self::quoteFilters($request);

        return view('storefront.city.couriers', [
            'city' => $city, 'cityLabel' => $this->cityName($city), 'filters' => $filters,
            'couriers' => Courier::available($city, $filters['veiculo'] ?? null)->where('public', true)->get(),
            'text' => Courier::quoteText('', $filters['o_que'] ?? null, $filters['de'] ?? null, $filters['para'] ?? null),
        ]);
    }

    public static function quoteFilters(Request $request): array
    {
        return $request->validate([
            'veiculo' => ['nullable', Rule::in(array_keys(Courier::VEHICLES))],
            'o_que' => ['nullable', 'string', 'max:200'], 'de' => ['nullable', 'string', 'max:120'], 'para' => ['nullable', 'string', 'max:120'],
        ]);
    }

    private function cities(): array
    {
        return $this->catalog->cities()->map(fn ($c) => $c['name'])->all() + config('commerce.cities_opening');
    }

    private function cityName(string $slug): string
    {
        return $this->cities()[$slug] ?? $this->catalog->stores($slug)->first()?->cityLabel() ?? $slug;
    }

    private function validated(Request $request, ?Courier $courier = null): array
    {
        $request->merge([
            'document' => strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $request->input('document'))),
            'whatsapp' => preg_replace('/\D/', '', (string) $request->input('whatsapp')),
        ]);
        $data = $request->validate([
            'city_slug' => ['required', Rule::in(array_keys($this->cities() + ($courier ? [$courier->city_slug => ''] : [])))],
            'kind' => ['required', Rule::in(array_keys(Courier::KINDS))],
            'name' => ['required', 'string', 'max:120'],
            'document' => ['required', 'regex:/^(\d{11}|[0-9A-Z]{12}\d{2})$/', Rule::unique('commerce_couriers')->where('city_slug', (string) $request->input('city_slug'))->ignore($courier?->id)],
            'whatsapp' => ['required', 'regex:/^\d{10,13}$/'],
            'vehicles' => ['required', 'array'],
            'vehicles.*' => [Rule::in(array_keys(Courier::VEHICLES))],
            'areas' => ['nullable', 'string', 'max:300'],
            'price_note' => ['nullable', 'string', 'max:300'],
            'hours_note' => ['nullable', 'string', 'max:200'],
            'public' => ['nullable', 'boolean'],
            'paused' => ['nullable', 'boolean'],
            'terms' => $courier ? ['nullable'] : ['accepted'],
        ], ['document.unique' => 'Já recebemos um cadastro com este CPF ou CNPJ. Fale com a Foxy para mudar.', 'terms.accepted' => 'Confirme a declaração para se cadastrar.'],
            ['city_slug' => 'cidade', 'kind' => 'tipo', 'name' => 'nome', 'document' => 'CPF ou CNPJ', 'whatsapp' => 'WhatsApp', 'vehicles' => 'veículos']);
        unset($data['terms']);
        $data['vehicles'] = array_values(array_unique($data['vehicles']));

        return ['public' => (bool) ($data['public'] ?? false), 'paused' => (bool) ($data['paused'] ?? false)] + $data;
    }
}
