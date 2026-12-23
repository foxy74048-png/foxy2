<?php

namespace App\Commerce\Http;

use App\Commerce\City\CityRequest;
use App\Platform\Exports\Export;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Foxy Admin: o que cada cidade procura (mostra que tipo de loja falta) e apagar pedido impróprio. */
class CityRequestAdminController
{
    public function index(Request $request): View|Response
    {
        $requests = CityRequest::latest()->orderByDesc('id');
        if ($format = Export::requested($request)) {
            return (new Export('O que os moradores procuram'))->section(null, ['Cidade' => 'text', 'O que procura' => 'text', 'Tipo de loja' => 'text', 'Bairro' => 'text', 'Lojas que chamaram' => 'int', 'Data' => 'date'],
                $requests->get()->map(fn (CityRequest $r) => [$r->city_slug, $r->item, $r->segmentLabel(), $r->neighborhood, count($r->answered_by ?? []), $r->created_at]))->download($format);
        }

        return view('commerce.city-requests.admin', ['requests' => $requests->paginate(30)]);
    }

    public function destroy(CityRequest $cityRequest): RedirectResponse
    {
        $cityRequest->delete();

        return back()->with('status', 'Pedido apagado.');
    }
}
