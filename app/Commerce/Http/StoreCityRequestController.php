<?php

namespace App\Commerce\Http;

use App\Commerce\City\CityRequest;
use App\Commerce\Insights\Export;
use App\Platform\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Loja aprovada na cidade: vê o que os moradores procuram e responde pelo WhatsApp. */
class StoreCityRequestController
{
    public function index(Request $request): View|Response
    {
        $store = $request->attributes->get('commerce.store');
        $segment = $request->validate(['segmento' => ['nullable', Rule::in(array_keys(config('commerce.segments')))]])['segmento'] ?? null;
        // Pedido sem segmento interessa a todas as lojas.
        $query = CityRequest::open((string) $store->city_slug)->when($segment, fn ($q, $s) => $q->where(fn ($q) => $q->where('segment', $s)->orWhereNull('segment')));

        if ($format = Export::requested($request)) {
            return (new Export('O que estão procurando'))->section(null, ['O que procura' => 'text', 'Tipo de loja' => 'text', 'Bairro' => 'text', 'Nome' => 'text', 'Pedido em' => 'date', 'Já chamei' => 'text'],
                ($store->inCity() ? $query->get() : collect())->map(fn (CityRequest $r) => [$r->item, $r->segmentLabel(), $r->neighborhood, $r->firstName(), $r->created_at, $r->answeredBy($store) ? 'Sim' : 'Não']))->download($format);
        }

        return view('commerce.city-requests.index', ['requests' => $store->inCity() ? $query->paginate(30)->withQueryString() : collect(), 'inCity' => $store->inCity(), 'segment' => $segment, 'store' => $store]);
    }

    public function answer(Request $request, string $cityRequest): RedirectResponse
    {
        $store = $request->attributes->get('commerce.store');
        abort_unless($store->inCity(), 403);
        $found = CityRequest::open($store->city_slug)->findOrFail($cityRequest);
        $link = $found->answer($store);
        Audit::record('commerce.city_request.answered', subject: $store, metadata: ['request' => $found->id]);

        return redirect()->away($link);
    }
}
