<x-core::layout title="Entregadores e fretes" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>
    <x-slot:actions>@include('commerce.export.buttons')</x-slot:actions>
    @include('commerce.status')
    @if (! $inCity)
        <div class="card">Esta lista é para lojas aprovadas no Commerce da Cidade. Peça a entrada em <a href="{{ route('commerce.store.settings') }}#cidade">Loja própria › Commerce da Cidade</a>.</div>
    @else
        <p class="muted" style="margin-top:0;">Motoboys, agências e fretes da sua cidade. Preço, prazo e pagamento você combina direto com a pessoa. Para entregar um pedido, use "Chamar entregador" na tela do pedido.</p>
        <form class="card form-grid" method="GET" action="{{ route('commerce.couriers') }}" style="align-items:end;">
            <div><label for="veiculo">Veículo</label><select id="veiculo" name="veiculo"><option value="">Qualquer um</option>@foreach (\App\Commerce\City\Courier::VEHICLES as $k => $l)<option value="{{ $k }}" @selected(($filters['veiculo'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="o_que">O que levar</label><input id="o_que" name="o_que" value="{{ $filters['o_que'] ?? '' }}" maxlength="200" placeholder="Ex.: sofá de 3 lugares"></div>
            <div><label for="de">Retirada</label><input id="de" name="de" value="{{ $filters['de'] ?? '' }}" maxlength="120" placeholder="Bairro ou endereço da loja"></div>
            <div><label for="para">Entrega</label><input id="para" name="para" value="{{ $filters['para'] ?? '' }}" maxlength="120" placeholder="Bairro"></div>
            <div><button type="submit">Filtrar e montar o pedido de orçamento</button></div>
        </form>
        <div class="stack" style="margin-top:16px;">
            @forelse ($couriers as $c)
                <div class="card" style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center;">
                    <div><strong>{{ $c->name }}</strong> <span class="muted">{{ \App\Commerce\City\Courier::KINDS[$c->kind] }} · {{ $c->vehiclesLabel() }}</span>
                        @foreach (['Atende' => $c->areas, 'Preço' => $c->price_note, 'Horário' => $c->hours_note] as $l => $v)@if ($v)<div class="helper">{{ $l }}: {{ $v }}</div>@endif @endforeach</div>
                    <a class="button" href="{{ $c->whatsappLink($text) }}" target="_blank" rel="noopener">Pedir orçamento</a>
                </div>
            @empty
                <div class="card"><div class="empty">Ninguém com esse filtro por enquanto. Conhece um entregador? Mande o cadastro: <a href="{{ route('commerce.city.courier.create') }}">{{ route('commerce.city.courier.create') }}</a></div></div>
            @endforelse
        </div>
    @endif
</x-core::layout>
