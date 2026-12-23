<x-core::layout title="O que procuram" product="Foxy Admin" subtitle="Administrativo da Foxy">
    <x-slot:nav>@include('admin.nav')</x-slot:nav>
    <x-slot:actions>@include('commerce.export.buttons')</x-slot:actions>
    @if (session('status'))<div class="alert success">{{ session('status') }}</div>@endif
    <p class="muted" style="margin-top:0;">Pedidos dos moradores no Commerce da Cidade. Mostram que tipo de loja falta em cada cidade. São apagados {{ \App\Commerce\City\CityRequest::KEEP_DAYS }} dias depois de vencer.</p>
    @forelse ($requests as $r)
        <div class="card" style="margin-top:12px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center;">
            <div style="flex:1 1 280px;min-width:0;overflow-wrap:anywhere;"><strong style="white-space:pre-line;">{{ $r->item }}</strong><div class="helper">{{ $r->city_slug }}{{ $r->neighborhood ? ' · '.$r->neighborhood : '' }} · {{ $r->segmentLabel() }} · {{ $r->created_at->format('d/m/Y') }} · {{ $r->expires_at->isPast() ? 'vencido' : 'aberto' }} · {{ count($r->answered_by ?? []) }} loja(s) chamaram</div></div>
            <form method="POST" action="{{ route('admin.city-requests.destroy', $r) }}" onsubmit="return confirm('Apagar este pedido?');">@csrf<button type="submit" class="secondary">Apagar</button></form>
        </div>
    @empty
        <div class="card"><div class="empty">Nenhum pedido ainda.</div></div>
    @endforelse
    <div style="margin-top:12px;">{{ $requests->links() }}</div>
</x-core::layout>
