<?php

namespace App\Commerce\Http;

use App\Commerce\City\CityCatalog;
use App\Commerce\City\Place;
use App\Commerce\Commerce;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Perto de mim": guarda o lugar e o raio só nesta visita e leva para a cidade certa. */
class CityPlaceController
{
    public function __construct(private CityCatalog $catalog) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-34,6'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-74,-28'],
            'km' => ['nullable', Rule::in(Place::RADIUS)],
            'city' => ['nullable', 'string', 'max:90'],
        ]);
        $current = Place::current($request);
        $km = (int) ($data['km'] ?? $current?->km ?? 5);
        $demo = ($data['city'] ?? null) === Commerce::DEMO_CITY;
        // Na demonstração, a pessoa "está" no centro da cidade de exemplo, de onde quer que veja.
        [$lat, $lng] = $demo ? Commerce::DEMO_CENTER : [$data['lat'] ?? $current?->latitude, $data['lng'] ?? $current?->longitude];
        if ($lat === null) {
            return back()->with('status', 'Não recebemos a sua localização. Escolha a cidade para ver as lojas.');
        }
        $place = Place::remember($request, (float) $lat, (float) $lng, $km);
        if ($demo) {
            return redirect()->route('commerce.city.show', Commerce::DEMO_CITY);
        }

        // Vindo da lista de cidades: abre a da loja mais próxima.
        $city = $data['city'] ?? null;
        if (! $city || $this->catalog->stores($city)->isEmpty()) {
            $city = $this->catalog->nearestCity($place);
        }
        if (! $city) {
            Place::forget($request);

            return redirect()->route('commerce.city.index')->with('status', 'Ainda não temos lojas perto de você.');
        }

        return redirect()->route('commerce.city.show', $city);
    }

    public function forget(Request $request): RedirectResponse
    {
        Place::forget($request);

        return back();
    }
}
