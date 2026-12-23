<x-storefront::city-layout :title="'Sacola — Lojas de '.$cityLabel" description="Sua sacola com as lojas da cidade." :city="$city" noindex>
    @php($money = fn ($c) => \App\Commerce\Catalog\Money::format($c))
    <h1>Sua sacola</h1>
    @if ($errors->any())<div class="card" role="alert" style="border-color:#c53030;margin-bottom:16px;">{{ $errors->first() }}</div>@endif

    @if ($bags->isEmpty())
        <div class="card">A sacola está vazia. <a href="{{ route('commerce.city.show', $city) }}">Ver as lojas de {{ $cityLabel }}</a></div>
    @else
        <p class="muted">Vai um pedido para cada loja. Cada uma recebe o próprio Pix e faz a própria entrega.</p>
        <form method="POST" action="{{ route('commerce.city.bag.place', $city) }}" style="display:grid;gap:16px;max-width:760px;">
            @csrf
            @foreach ($bags as $bag)
                @php($s = $bag['store'])
                <div class="card">
                    <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;"><strong>{{ $s->name }}</strong><a href="{{ route('commerce.storefront.cart', $s->slug) }}">Mudar itens</a></div>
                    @foreach ($bag['lines'] as $l)
                        <div style="display:flex;justify-content:space-between;gap:12px;margin-top:6px;"><span>{{ $l['quantity'] }}× {{ $l['variant']->fullName() }}@if ($l['quantity'] > $l['available']) <strong>(só {{ $l['available'] }} disponível)</strong>@endif</span><span style="white-space:nowrap;">{{ $money($l['total_cents']) }}</span></div>
                    @endforeach
                    <div style="display:flex;justify-content:space-between;margin:8px 0;"><strong>Produtos</strong><strong>{{ $money($bag['lines']->sum('total_cents')) }}</strong></div>
                    <div><strong>Entrega</strong>@include('storefront._delivery', ['store' => $s, 'field' => 'delivery['.$s->id.']', 'chosen' => old('delivery.'.$s->id)])</div>
                    <div class="muted"><a href="{{ route('commerce.storefront.privacy', $s->slug) }}" target="_blank">Como a loja usa os seus dados</a></div>
                </div>
            @endforeach
            <div class="card" style="display:grid;gap:12px;">
                <label>Seu nome<input name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name"></label>
                <label>WhatsApp<input name="phone" value="{{ old('phone') }}" required maxlength="30" autocomplete="tel" inputmode="tel"></label>
                <label>E-mail (para receber os pedidos)<input type="email" name="email" value="{{ old('email') }}" maxlength="255" autocomplete="email"></label>
                <label>Endereço em {{ $cityLabel }} (rua, número e bairro)<input name="address" value="{{ old('address') }}" maxlength="500" autocomplete="street-address"></label>
                <label>Observação<input name="notes" value="{{ old('notes') }}" maxlength="1000"></label>
                <p class="muted" style="margin:0;">Seus dados vão só para as lojas desta sacola. As peças ficam reservadas por 48 horas.</p>
                <div><button class="btn" type="submit">{{ $bags->count() === 1 ? 'Fazer o pedido e ver o Pix' : 'Fazer os '.$bags->count().' pedidos e ver os Pix' }}</button></div>
            </div>
        </form>
    @endif
</x-storefront::city-layout>
