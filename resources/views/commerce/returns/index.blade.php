<x-core::layout title="Devoluções" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>
    <x-slot:head>@include('platform.charts.assets')</x-slot:head>
    <x-slot:actions>@include('commerce.export.buttons')</x-slot:actions>
    @include('commerce.status')
    @php($money = fn ($c) => \App\Commerce\Catalog\Money::format($c))
    <p class="muted" style="margin-top:0;">Para registrar uma devolução, abra o pedido. Quem comprou pela loja também pode pedir pela página do pedido.</p>
    <form class="card filters-row" method="GET" action="{{ route('commerce.returns') }}">
        <div><label for="situacao">Situação</label><select id="situacao" name="situacao"><option value="">Todas</option>@foreach (\App\Commerce\Returns\OrderReturn::STATUSES as $k => $l)<option value="{{ $k }}" @selected(($filters['situacao'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="de">De</label><input id="de" type="date" name="de" value="{{ $filters['de'] ?? '' }}"></div>
        <div><label for="ate">Até</label><input id="ate" type="date" name="ate" value="{{ $filters['ate'] ?? '' }}"></div>
        <div class="actions"><button type="submit">Filtrar</button></div>
    </form>
    <div class="card" style="margin-top:16px;">
        @if ($returns->isEmpty())<div class="empty">Nenhuma devolução aqui.</div>@else
        <div class="table-wrap"><table>
            <thead><tr><th>Pedido</th><th>Cliente</th><th>Data</th><th>Motivo</th><th class="num">Valor</th><th>Situação</th><th>Dinheiro</th></tr></thead>
            <tbody>@foreach ($returns as $r)<tr>
                <td><a href="{{ route('commerce.orders.show', $r->order_id) }}#devolucao">#{{ $r->order->number }}</a></td><td>{{ $r->order->customer?->name ?? '—' }}</td><td>{{ $r->created_at->format('d/m/Y') }}</td><td>{{ $r->kindLabel() }}</td>
                <td class="num">{{ $r->status === 'done' ? $money($r->refund_cents) : '—' }}</td><td><span @class(['badge', 'success' => $r->status === 'done', 'danger' => $r->status === 'requested'])>{{ $r->statusLabel() }}</span></td><td>{{ $r->moneyLabel() }}</td></tr>@endforeach</tbody>
        </table></div>@endif
    </div>
    <div style="margin-top:12px;">{{ $returns->links() }}</div>
</x-core::layout>
