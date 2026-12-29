<?php

namespace App\Commerce\Http;

use App\Commerce\Channels\ChannelConnection;
use App\Commerce\Channels\ChannelError;
use App\Commerce\Channels\Channels;
use App\Commerce\Channels\ProvidesShippingLabels;
use App\Commerce\Fulfillment\FulfillmentService;
use App\Commerce\Insights\Export;
use App\Commerce\Orders\Order;
use App\Commerce\Stores\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Expedição (docs/09, seção 12): fila por etapa e forma de envio, separar em lote, lista de separação,
 * conferência pelo leitor, etiquetas e despacho em lote.
 */
class FulfillmentController
{
    public function __construct(private FulfillmentService $fulfillment) {}

    public function index(Request $request): View|Response
    {
        $filters = $request->validate([
            'etapa' => ['nullable', Rule::in(array_keys(FulfillmentService::STAGES))],
            'envio' => ['nullable', Rule::in([...array_keys(Order::SHIPPING_METHODS), 'sem'])],
            'canal' => ['nullable', Rule::in(array_keys(Order::CHANNELS))],
        ]);
        $query = $this->fulfillment->queue($filters['etapa'] ?? null, $filters['envio'] ?? null, $filters['canal'] ?? null)->with('customer', 'items');

        if ($format = Export::requested($request)) {
            return (new Export('Expedição'))
                ->filters([
                    'Etapa' => FulfillmentService::STAGES[$filters['etapa'] ?? ''] ?? null,
                    'Envio' => $filters['envio'] ?? null ? (Order::SHIPPING_METHODS[$filters['envio']] ?? 'Sem forma de envio') : null,
                    'Canal' => isset($filters['canal']) ? Order::CHANNELS[$filters['canal']] : null,
                ])
                ->section(null, ['Pedido' => 'int', 'Canal' => 'text', 'Cliente' => 'text', 'Envio' => 'text', 'Prazo' => 'datetime', 'Etapa' => 'text', 'Peças' => 'int'],
                    $query->get()->map(fn (Order $o) => [$o->number, $o->channelLabel(), $o->customer?->name, $o->shippingLabel(), $o->ship_by,
                        FulfillmentService::STAGES[$o->fulfillmentStage()] ?? null, (int) $o->items->sum(fn ($i) => $i->remaining())]))
                ->download($format);
        }

        return view('commerce.fulfillment.index', [
            'orders' => $query->paginate(100)->withQueryString(),
            'summary' => $this->fulfillment->summary(),
            'filters' => $filters,
        ]);
    }

    /** Separar os selecionados e abrir a lista de separação deles. */
    public function pick(Request $request): RedirectResponse
    {
        $orders = $this->selected($request);
        $moved = $this->fulfillment->startPicking($orders);

        return redirect()->route('commerce.fulfillment.picking', ['ids' => $orders->pluck('id')->all()])
            ->with('status', $moved ? "{$moved} pedido(s) passaram para \"Separando\"." : 'Os pedidos já estavam em separação.');
    }

    public function picking(Request $request): View
    {
        $orders = $this->selected($request)->load('items.variant', 'customer');

        return view('commerce.fulfillment.picking', [
            'orders' => $orders,
            'lines' => $this->fulfillment->pickingList($orders),
            'store' => Store::first(),
        ]);
    }

    public function check(Order $order): View
    {
        return view('commerce.fulfillment.check', [
            'order' => $order->load('customer'),
            'units' => $this->fulfillment->units($order),
        ]);
    }

    public function confirmCheck(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['codes' => ['nullable', 'array', 'max:2000'], 'codes.*' => ['nullable', 'string', 'max:60'], 'sem_leitor' => ['nullable', 'boolean']]);

        $request->boolean('sem_leitor')
            ? $this->fulfillment->confirmWithoutScan($order)
            : $this->fulfillment->check($order, $data['codes'] ?? []);

        $next = $this->fulfillment->queue('separando')->where('id', '!=', $order->id)->first();

        return ($next ? redirect()->route('commerce.fulfillment.check', $next) : redirect()->route('commerce.fulfillment', ['etapa' => 'despachar']))
            ->with('status', "Pedido #{$order->number} conferido: pronto para despachar.");
    }

    public function ship(Request $request): RedirectResponse
    {
        $request->validate(['tracking' => ['nullable', 'array'], 'tracking.*' => ['nullable', 'string', 'max:60']]);
        $shipped = $this->fulfillment->ship($this->selected($request), $request->input('tracking', []));

        return back()->with('status', "{$shipped} pedido(s) marcados como enviados.");
    }

    /**
     * Etiquetas: dos pedidos de marketplace, o arquivo do canal (um botão por conta); dos outros, a etiqueta
     * do Foxy para imprimir (remetente e destinatário).
     */
    public function labels(Request $request): View
    {
        $orders = $this->selected($request)->load('customer', 'connection', 'items');
        [$fromChannel, $own] = $orders->partition(fn (Order $o) => $o->external_shipment_id && $o->connection && $this->labelConnector($o->connection));

        return view('commerce.fulfillment.labels', [
            'own' => $own,
            'channelGroups' => $fromChannel->groupBy('connection_id')->map(fn (Collection $g) => ['connection' => $g->first()->connection, 'orders' => $g]),
            'store' => Store::first(),
        ]);
    }

    public function channelLabels(Request $request, ChannelConnection $connection): Response|RedirectResponse
    {
        $connector = $this->labelConnector($connection) ?? abort(404);
        $ids = $this->selected($request)->where('connection_id', $connection->id)->pluck('external_shipment_id')->filter()->unique()->values()->all();
        if ($ids === []) {
            return back()->withErrors(['labels' => 'Nenhum pedido selecionado tem envio nesse canal.']);
        }

        try {
            $file = $connector->shippingLabels($connection, $ids);
        } catch (ChannelError $e) {
            return back()->withErrors(['labels' => $e->getMessage()]);
        }

        return response($file['content'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => 'attachment; filename="etiquetas-'.$connection->channel.'-'.now()->format('Ymd-Hi').'.'.$file['extension'].'"',
        ]);
    }

    private function labelConnector(ChannelConnection $connection): ?ProvidesShippingLabels
    {
        if (! Channels::available($connection->channel)) {
            return null;
        }
        $connector = Channels::connector($connection->channel);

        return $connector instanceof ProvidesShippingLabels ? $connector : null;
    }

    /** @return Collection<int, Order> pedidos marcados na tela (só da loja atual, pelo escopo da organização) */
    private function selected(Request $request): Collection
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['string', 'max:30']],
            ['ids.required' => 'Marque pelo menos um pedido.'])['ids'];
        $orders = Order::whereIn('id', $ids)->orderBy('number')->get();
        if ($orders->isEmpty()) {
            throw ValidationException::withMessages(['ids' => 'Marque pelo menos um pedido.']);
        }

        return $orders;
    }
}
