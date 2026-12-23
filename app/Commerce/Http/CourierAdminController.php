<?php

namespace App\Commerce\Http;

use App\Commerce\City\Courier;
use App\Platform\Exports\Export;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Tela do Foxy Admin para os entregadores. Fica no Commerce, dono da tabela: o Admin não lê dados de produto. */
class CourierAdminController
{
    public function index(Request $request): View|Response
    {
        $status = $request->validate(['situacao' => ['nullable', Rule::in(array_keys(Courier::STATUSES))]])['situacao'] ?? 'pending';
        $couriers = Courier::where('status', $status)->latest();
        if ($format = Export::requested($request)) {
            return (new Export('Entregadores'))->filters(['Situação' => Courier::STATUSES[$status]])
                ->section(null, ['Nome' => 'text', 'Tipo' => 'text', 'CPF/CNPJ' => 'text', 'WhatsApp' => 'text', 'Cidade' => 'text', 'Veículos' => 'text', 'Cadastro' => 'date'],
                    $couriers->get()->map(fn (Courier $c) => [$c->name, Courier::KINDS[$c->kind], $c->document, $c->whatsapp, $c->city_slug, $c->vehiclesLabel(), $c->created_at]))->download($format);
        }

        return view('commerce.couriers.admin', [
            'couriers' => $couriers->paginate(30)->withQueryString(), 'status' => $status,
            'counts' => Courier::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function decide(Request $request, Courier $courier): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['approved', 'refused'])], 'note' => ['nullable', 'required_if:status,refused', 'string', 'max:300']], [], ['note' => 'motivo']);
        $courier->update(['status' => $data['status'], 'note' => $data['status'] === 'refused' ? $data['note'] : null]);

        return back()->with('status', $courier->name.': '.mb_strtolower(Courier::STATUSES[$courier->status]).'.');
    }
}
