<x-storefront::city-layout :title="'Entregas e fretes em '.$cityLabel" :description="'Motoboys, carretos e fretes em '.$cityLabel.'.'" :city="$city" noindex>
    <h1>Entregas e fretes em {{ $cityLabel }}</h1>
    <p class="muted">Diga o que precisa levar e chame no WhatsApp. Preço, prazo e pagamento são combinados direto com quem faz o serviço. A Foxy só apresenta o contato.</p>
    <form class="card" method="GET" action="{{ route('commerce.city.couriers', $city) }}" style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));align-items:end;">
        <label>Veículo<select name="veiculo"><option value="">Qualquer um</option>@foreach (\App\Commerce\City\Courier::VEHICLES as $k => $l)<option value="{{ $k }}" @selected(($filters['veiculo'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></label>
        <label>O que levar<input name="o_que" value="{{ $filters['o_que'] ?? '' }}" maxlength="200" placeholder="Ex.: geladeira"></label>
        <label>Do bairro<input name="de" value="{{ $filters['de'] ?? '' }}" maxlength="120"></label>
        <label>Para o bairro<input name="para" value="{{ $filters['para'] ?? '' }}" maxlength="120"></label>
        <button class="btn" type="submit">Procurar</button>
    </form>
    <div class="stores" style="margin-top:16px;">
        @forelse ($couriers as $c)
            <div class="card"><strong>{{ $c->name }}</strong><div class="muted">{{ \App\Commerce\City\Courier::KINDS[$c->kind] }} · {{ $c->vehiclesLabel() }}</div>
                @foreach (['Atende' => $c->areas, 'Preço' => $c->price_note, 'Horário' => $c->hours_note] as $l => $v)@if ($v)<div class="muted">{{ $l }}: {{ $v }}</div>@endif @endforeach
                <a class="btn" style="margin-top:10px;" href="{{ $c->whatsappLink($text) }}" target="_blank" rel="noopener">Pedir orçamento</a></div>
        @empty
            <div class="card">Ninguém com esse filtro por enquanto.</div>
        @endforelse
    </div>
    <p style="margin-top:24px;"><a href="{{ route('commerce.city.courier.create') }}">Faço entregas ou fretes e quero aparecer aqui</a></p>
</x-storefront::city-layout>
