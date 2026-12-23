<x-core::layout title="Estão procurando" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>
    <x-slot:actions>@include('commerce.export.buttons')</x-slot:actions>
    @include('commerce.status')
    @if (! $inCity)
        <div class="card">Esta lista é para lojas aprovadas no Commerce da Cidade. Peça a entrada em <a href="{{ route('commerce.store.settings') }}#cidade">Loja própria › Commerce da Cidade</a>.</div>
    @else
        <p class="muted" style="margin-top:0;">Moradores que não acharam o que queriam no catálogo e deixaram o pedido. Tem o produto? Chame no WhatsApp. Cada pedido fica aqui por {{ \App\Commerce\City\CityRequest::DAYS }} dias.</p>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="{{ route('commerce.city-requests') }}" @class(['button', 'secondary' => $segment])>Todos</a>
            @if ($store->segment)<a href="{{ route('commerce.city-requests', ['segmento' => $store->segment]) }}" @class(['button', 'secondary' => $segment !== $store->segment])>Só {{ $store->segmentLabel() }}</a>@endif
        </div>
        <div class="stack" style="margin-top:16px;">
            @forelse ($requests as $r)
                <div class="card" style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center;">
                    <div style="flex:1 1 280px;min-width:0;overflow-wrap:anywhere;"><strong style="white-space:pre-line;">{{ $r->item }}</strong>
                        <div class="helper">{{ $r->firstName() }}{{ $r->neighborhood ? ' · '.$r->neighborhood : '' }} · {{ $r->segmentLabel() }} · {{ $r->created_at->timezone('America/Sao_Paulo')->format('d/m H:i') }}</div>
                        @if ($r->answeredBy($store))<div class="helper">Você já chamou esta pessoa.</div>@endif</div>
                    <form method="POST" action="{{ route('commerce.city-requests.answer', $r->id) }}" target="_blank">@csrf<button type="submit" @class(['secondary' => $r->answeredBy($store)])>{{ $r->answeredBy($store) ? 'Chamar de novo' : 'Tenho! Chamar no WhatsApp' }}</button></form>
                </div>
            @empty
                <div class="card"><div class="empty">Ninguém procurando agora. Quando alguém pedir, aparece aqui e no Painel.</div></div>
            @endforelse
        </div>
        <div style="margin-top:12px;">{{ $requests->links() }}</div>
    @endif
</x-core::layout>
