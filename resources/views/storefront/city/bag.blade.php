<x-storefront::city-layout :title="'Sacola — Lojas de '.$cityLabel" description="Sua sacola com as lojas da cidade." :city="$city" :bag="$bags->sum(fn ($b) => $b['lines']->sum('quantity'))" noindex>
    @php($money = fn ($c) => \App\Commerce\Catalog\Money::format($c))
    <h1>Sua sacola</h1>
    @if (session('status'))<div class="card" role="status" style="border-color:#2f855a;margin-bottom:16px;">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="card" role="alert" style="border-color:#c53030;margin-bottom:16px;">{{ $errors->first() }}</div>@endif

    @if ($bags->isEmpty())
        <div class="card">A sacola está vazia. <a href="{{ route('commerce.city.show', $city) }}">Ver as lojas de {{ $cityLabel }}</a></div>
    @else
        <p class="muted">Vai um pedido para cada loja. Cada uma recebe o próprio Pix e faz a própria entrega. <a href="{{ route('commerce.city.show', $city) }}">Continuar comprando</a></p>
        <form method="POST" action="{{ route('commerce.city.bag.place', $city) }}" style="display:grid;gap:16px;max-width:760px;" id="bag">
            @csrf
            {{-- Enter em qualquer campo faz o pedido, e não o primeiro "Tirar" da lista. --}}
            <button type="submit" hidden></button>
            @foreach ($bags as $bag)
                @php($s = $bag['store'])
                <div class="card">
                    <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;"><strong>{{ $s->name }}</strong>@if ($s->city_slug !== $city)<span class="muted">{{ $s->cityLabel() }}</span>@endif</div>
                    @foreach ($bag['lines'] as $l)
                        <div class="item">
                            @if ($photo = $l['variant']->product->images->first()?->file?->url())<img src="{{ $photo }}" alt="" loading="lazy">@endif
                            <span class="what">{{ $l['variant']->fullName() }}@if ($l['quantity'] > $l['available']) <strong>(só {{ $l['available'] }} disponível)</strong>@endif</span>
                            <input type="number" name="items[{{ $l['variant']->id }}]" value="{{ $l['quantity'] }}" min="0" max="99" required inputmode="numeric" data-quantity aria-label="Quantidade de {{ $l['variant']->fullName() }}">
                            <span style="white-space:nowrap;">{{ $money($l['total_cents']) }}</span>
                            <button class="link" name="remove" value="{{ $l['variant']->id }}" formaction="{{ route('commerce.city.bag.update', $city) }}" formnovalidate aria-label="Tirar {{ $l['variant']->fullName() }}">Tirar</button>
                        </div>
                    @endforeach
                    <div style="display:flex;justify-content:space-between;margin:8px 0;"><strong>Produtos</strong><strong>{{ $money($bag['lines']->sum('total_cents')) }}</strong></div>
                    <div><strong>Entrega</strong>@include('storefront._delivery', ['store' => $s, 'field' => 'delivery['.$s->id.']', 'chosen' => old('delivery.'.$s->id)])</div>
                    <div class="muted"><a href="{{ route('commerce.storefront.privacy', $s->slug) }}" target="_blank">Como a loja usa os seus dados</a></div>
                </div>
            @endforeach
            <div class="card" style="display:grid;gap:12px;">
                <label>Seu nome<input name="name" value="{{ old('name', $buyer['name'] ?? '') }}" required maxlength="120" autocomplete="name"></label>
                <label>WhatsApp<input name="phone" value="{{ old('phone', $buyer['phone'] ?? '') }}" required maxlength="30" autocomplete="tel" inputmode="tel"></label>
                <label>E-mail (para receber os pedidos)<input type="email" name="email" value="{{ old('email', $buyer['email'] ?? '') }}" maxlength="255" autocomplete="email"></label>
                <label>Endereço em {{ \Illuminate\Support\Str::beforeLast($cityLabel, ' - ') }} (rua, número e bairro)<input name="address" value="{{ old('address', $buyer['address'] ?? '') }}" maxlength="500" autocomplete="street-address"></label>
                <label>Observação<input name="notes" value="{{ old('notes') }}" maxlength="1000"></label>
                <p class="muted" style="margin:0;">Seus dados vão só para as lojas desta sacola. As peças ficam reservadas por 48 horas.</p>
                <div><button class="btn" type="submit" data-place>{{ $bags->count() === 1 ? 'Fazer o pedido e ver o Pix' : 'Fazer os '.$bags->count().' pedidos e ver os Pix' }}</button></div>
            </div>
            <button type="submit" hidden id="bag-update" formaction="{{ route('commerce.city.bag.update', $city) }}" formnovalidate></button>
        </form>
        <script>
        document.querySelectorAll('[data-quantity]').forEach(function (i) { i.addEventListener('change', function () { if (i.checkValidity()) document.getElementById('bag-update').click(); }); });
        </script>
    @endif
</x-storefront::city-layout>
