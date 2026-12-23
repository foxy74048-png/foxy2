<?php

namespace App\Commerce\Http;

use App\Commerce\City\CityCatalog;
use App\Commerce\City\CityRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Morador: diz o que procura, acompanha quantas lojas chamaram e apaga quando quiser (link assinado, sem login). */
class CityRequestController
{
    public function __construct(private CityCatalog $catalog) {}

    public function create(Request $request, string $city): View
    {
        $data = $request->validate(['item' => ['nullable', 'string', 'max:300']]);

        return view('storefront.city.request', ['city' => $city, 'cityLabel' => $this->cityLabel($city), 'item' => $data['item'] ?? '']);
    }

    public function store(Request $request, string $city): RedirectResponse
    {
        $this->cityLabel($city);
        $request->merge(['whatsapp' => preg_replace('/\D/', '', (string) $request->input('whatsapp'))]);
        $data = $request->validate([
            'item' => ['required', 'string', 'min:3', 'max:1000'],
            'segment' => ['nullable', Rule::in(array_keys(config('commerce.segments')))],
            'neighborhood' => ['nullable', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:120'],
            'whatsapp' => ['required', 'regex:/^\d{10,13}$/'],
            'terms' => ['accepted'],
        ], ['terms.accepted' => 'Marque que as lojas podem chamar você no WhatsApp.'],
            ['item' => 'o que você procura', 'segment' => 'tipo de loja', 'neighborhood' => 'bairro', 'name' => 'nome', 'whatsapp' => 'WhatsApp']);
        unset($data['terms']);
        if (CityRequest::open($city)->where('whatsapp', $data['whatsapp'])->count() >= CityRequest::MAX_OPEN) {
            throw ValidationException::withMessages(['item' => 'Este WhatsApp já tem '.CityRequest::MAX_OPEN.' pedidos abertos. Apague um deles ou espere as respostas.']);
        }
        $created = CityRequest::create($data + ['city_slug' => $city, 'accepted_terms_at' => now(), 'expires_at' => now()->addDays(CityRequest::DAYS)]);

        return redirect()->to($created->manageUrl())->with('status', 'Pedido enviado! As lojas que tiverem chamam você no WhatsApp.');
    }

    public function manage(CityRequest $cityRequest): View
    {
        return view('storefront.city.request-sent', ['cityRequest' => $cityRequest]);
    }

    public function destroy(CityRequest $cityRequest): RedirectResponse
    {
        $city = $cityRequest->city_slug;
        $cityRequest->delete();

        return redirect()->route('commerce.city.show', $city)->with('status', 'Pedido apagado. As lojas não veem mais o seu contato.');
    }

    /** Só onde já existe loja no ar para responder. */
    private function cityLabel(string $city): string
    {
        return ($this->catalog->stores($city)->first() ?? abort(404))->cityLabel();
    }
}
