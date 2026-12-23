<?php

namespace App\Commerce\Http;

use App\Commerce\City\Courier;
use App\Commerce\Insights\Export;
use App\Commerce\Orders\Order;
use App\Commerce\Stores\Store;
use App\Platform\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Entregadores para a loja: ver quem atende a cidade, pedir orçamento e chamar para um pedido. Só loja aprovada na cidade. */
class StoreCourierController
{
    public function index(Request $request): View|Response
    {
        $store = $request->attributes->get('commerce.store');
        $filters = CourierController::quoteFilters($request);
        $couriers = $store->inCity() ? Courier::available($store->city_slug, $filters['veiculo'] ?? null)->get() : collect();

        if ($format = Export::requested($request)) {
            return (new Export('Entregadores e fretes'))->section(null, ['Nome' => 'text', 'Tipo' => 'text', 'Veículos' => 'text', 'WhatsApp' => 'text', 'Onde atende' => 'text', 'Preço' => 'text', 'Horário' => 'text'],
                $couriers->map(fn (Courier $c) => [$c->name, Courier::KINDS[$c->kind], $c->vehiclesLabel(), $c->whatsapp, $c->areas, $c->price_note, $c->hours_note]))->download($format);
        }

        return view('commerce.couriers.index', [
            'couriers' => $couriers, 'filters' => $filters, 'inCity' => $store->inCity(),
            'text' => Courier::quoteText('Sou da loja '.$store->name.'.', $filters['o_que'] ?? null, $filters['de'] ?? $store->delivery['pickup_address'] ?? null, $filters['para'] ?? null),
        ]);
    }

    /** Anota o entregador no pedido e abre o WhatsApp dele. Vai o bairro; nome, telefone e rua o lojista passa depois do aceite. */
    public function call(Request $request, Order $order): RedirectResponse
    {
        /** @var Store $store */
        $store = $request->attributes->get('commerce.store');
        $data = $request->validate(['courier_id' => ['required', 'string', 'max:30']], [], ['courier_id' => 'entregador']);
        $courier = $store->inCity() ? Courier::available($store->city_slug)->find($data['courier_id']) : null;
        if (! $courier || ! $order->canCallCourier()) {
            throw ValidationException::withMessages(['courier_id' => 'Este entregador não está disponível para este pedido.']);
        }
        $order->update(['courier_id' => $courier->id, 'courier_name' => $courier->name]);
        Audit::record('commerce.order.courier_called', subject: $order, metadata: ['courier' => $courier->id]);

        return redirect()->away($courier->whatsappLink(Courier::quoteText('Sou da loja '.$store->name.'.',
            'pedido #'.$order->number.', '.$order->items->sum('quantity').' item(ns)', $store->delivery['pickup_address'] ?? null, $order->shipping_address['district'] ?? $store->city_name)));
    }
}
