<?php

namespace App\Commerce\Http;

use App\Commerce\Catalog\Money;
use App\Commerce\Insights\Export;
use App\Commerce\Orders\Order;
use App\Commerce\Returns\OrderReturn;
use App\Commerce\Returns\OrderReturnNotification;
use App\Commerce\Returns\ReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Devoluções da loja: lista, concluir, encerrar sem devolução e desfazer. */
class OrderReturnController
{
    public function __construct(private ReturnService $returns) {}

    public function index(Request $request): View|Response
    {
        $filters = $request->validate([
            'situacao' => ['nullable', Rule::in(array_keys(OrderReturn::STATUSES))],
            'de' => ['nullable', 'date'],
            'ate' => ['nullable', 'date', 'after_or_equal:de'],
        ]);
        $query = OrderReturn::with('order.customer', 'payable')
            ->when($filters['situacao'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['de'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d.' 00:00:00'))
            ->when($filters['ate'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->orderByRaw("case when status = 'requested' then 0 else 1 end")->latest()->orderByDesc('id');

        if ($format = Export::requested($request)) {
            return (new Export('Devoluções'))
                ->filters(['Situação' => OrderReturn::STATUSES[$filters['situacao'] ?? ''] ?? null, 'De' => $filters['de'] ?? null, 'Até' => $filters['ate'] ?? null])
                ->section(null, ['Pedido' => 'int', 'Cliente' => 'text', 'Pedida em' => 'date', 'Motivo' => 'text', 'Peças' => 'text', 'Valor devolvido' => 'money', 'Situação' => 'text', 'Dinheiro' => 'text'],
                    $query->get()->map(fn (OrderReturn $r) => [$r->order->number, $r->order->customer?->name, $r->created_at, $r->kindLabel(),
                        collect($r->items)->map(fn ($i) => $i['quantity'].'× '.$i['name'])->implode('; '), $r->refund_cents, $r->statusLabel(), $r->moneyLabel()]))
                ->download($format);
        }

        return view('commerce.returns.index', ['returns' => $query->paginate(30)->withQueryString(), 'filters' => $filters]);
    }

    public function store(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(OrderReturn::KINDS))],
            'reason' => ['nullable', 'string', 'max:1000'],
            'returned' => ['required', 'array', 'max:200'],
            'returned.*.quantity' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'returned.*.damaged' => ['nullable', 'boolean'],
            'shipping' => ['nullable', 'boolean'],
            'refund' => ['nullable', 'string', 'max:20'],
            'refunded' => ['nullable', 'boolean'],
            'method' => ['nullable', Rule::in(array_diff(array_keys(Order::PAYMENT_METHODS), ['crediario', 'marketplace']))],
        ], [], ['kind' => 'motivo', 'reason' => 'observação', 'returned' => 'peças', 'refund' => 'valor a devolver']);

        $return = $this->returns->complete($order, $data['returned'], [
            'refund_cents' => filled($data['refund'] ?? null) ? (Money::toCents($data['refund']) ?? -1) : null,
        ] + $data);
        OrderReturnNotification::dispatchFor($request->attributes->get('commerce.store'), $order->fresh('customer'), $return);

        return back()->with('status', 'Devolução registrada: '.Money::format($return->refund_cents).'. '.$return->moneyLabel().'.');
    }

    public function refuse(Request $request, OrderReturn $return): RedirectResponse
    {
        $data = $request->validate(['answer' => ['required', 'string', 'min:5', 'max:1000']], [], ['answer' => 'resposta']);
        $this->returns->refuse($return, $data['answer']);
        OrderReturnNotification::dispatchFor($request->attributes->get('commerce.store'), $return->order, $return);

        return back()->with('status', 'Pedido encerrado. O cliente vê a sua resposta na página do pedido.');
    }

    public function undo(OrderReturn $return): RedirectResponse
    {
        $this->returns->undo($return);

        return back()->with('status', 'Devolução desfeita: a peça saiu do estoque de novo e a conta a pagar foi cancelada.');
    }
}
