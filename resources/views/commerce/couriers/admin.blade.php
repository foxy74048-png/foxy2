<x-core::layout title="Entregadores" product="Foxy Admin" subtitle="Administrativo da Foxy">
    <x-slot:nav>@include('admin.nav')</x-slot:nav>
    <x-slot:actions>@include('commerce.export.buttons')</x-slot:actions>
    @if (session('status'))<div class="alert success">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif
    <p class="muted" style="margin-top:0;">Motoboys, agências e fretes do Commerce da Cidade. Antes de aprovar, confira pelo WhatsApp a identidade e os documentos que a atividade pede.</p>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">@foreach (\App\Commerce\City\Courier::STATUSES as $k => $l)<a href="{{ route('admin.couriers', ['situacao' => $k]) }}" @class(['button', 'secondary' => $status !== $k])>{{ $l }} ({{ $counts[$k] ?? 0 }})</a>@endforeach</div>
    @forelse ($couriers as $c)
        <div class="card stack" style="margin-top:14px;">
            <div><strong>{{ $c->name }}</strong> · {{ \App\Commerce\City\Courier::KINDS[$c->kind] }} · {{ $c->vehiclesLabel() }}@if ($c->paused) <span class="badge">Pausado</span>@endif
                <div class="helper">CPF/CNPJ {{ $c->document }} · {{ $c->city_slug }} · cadastro {{ $c->created_at->format('d/m/Y') }} · {{ $c->public ? 'aparece para moradores' : 'só para lojas' }}</div>
                @foreach (['Atende' => $c->areas, 'Preço' => $c->price_note, 'Horário' => $c->hours_note, 'Motivo da recusa' => $c->note] as $l => $v)@if ($v)<div class="helper">{{ $l }}: {{ $v }}</div>@endif @endforeach
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;">
                <a class="button secondary" target="_blank" rel="noopener" href="{{ $c->whatsappLink('Olá! Aqui é da Foxy, sobre o seu cadastro de entregador no Commerce da Cidade. Para ver ou mudar o cadastro: '.$c->editUrl()) }}">WhatsApp com o link do cadastro</a>
                @if ($c->status !== 'approved')<form method="POST" action="{{ route('admin.couriers.decide', $c) }}">@csrf<button type="submit" name="status" value="approved">Aprovar</button></form>@endif
                @if ($c->status !== 'refused')
                    <form method="POST" action="{{ route('admin.couriers.decide', $c) }}" style="display:flex;gap:8px;align-items:end;">@csrf<div><label for="n-{{ $c->id }}">Motivo (a pessoa vê)</label><input id="n-{{ $c->id }}" name="note" maxlength="300" required></div><button class="button secondary" type="submit" name="status" value="refused">{{ $c->status === 'approved' ? 'Tirar da lista' : 'Recusar' }}</button></form>
                @endif
            </div>
        </div>
    @empty
        <div class="card" style="margin-top:14px;"><div class="empty">Ninguém aqui.</div></div>
    @endforelse
    <div style="margin-top:12px;">{{ $couriers->links() }}</div>
</x-core::layout>
