<x-storefront::city-layout :title="'Lojas de '.$cityLabel.' — Commerce da Cidade'" :description="'Veja as lojas de '.$cityLabel.' num lugar só e peça para receber em casa.'" :city="$city" :q="$filters['q']" :bag="$bagCount">
    @php
        $money = fn ($c) => \App\Commerce\Catalog\Money::format($c);
        $link = fn (array $change) => route('commerce.city.show', [$city] + array_filter(array_merge(['q' => $filters['q'], 'segmento' => $filters['segmento'], 'hoje' => $filters['hoje'] ? 1 : null], $change)));
    @endphp
    <h1>{{ $filters['q'] !== '' ? 'Busca por "'.$filters['q'].'" em '.$cityLabel : 'Lojas de '.$cityLabel }}</h1>

    <nav class="chips" aria-label="Filtros">
        <a href="{{ $link(['hoje' => $filters['hoje'] ? null : 1]) }}" @class(['on' => $filters['hoje']])>Entrega hoje</a>
        <a href="{{ $link(['segmento' => null]) }}" @class(['on' => ! $filters['segmento']])>Tudo</a>
        @foreach ($segments as $key => $label)<a href="{{ $link(['segmento' => $key]) }}" @class(['on' => $filters['segmento'] === $key])>{{ $label }}</a>@endforeach
    </nav>

    @if ($stores->isNotEmpty())
        <h2>Lojas</h2>
        <div class="stores">
            @foreach ($stores as $s)
                <a class="card store" href="{{ route('commerce.storefront.home', [$s->slug, 'via' => 'cidade']) }}">
                    <span class="logo" style="background: {{ $s->color() }};">@if ($s->logo)<img src="{{ $s->logo->url() }}" alt="">@else{{ mb_strtoupper(mb_substr($s->name, 0, 1)) }}@endif</span>
                    <span>
                        <strong>{{ $s->name }}</strong>
                        <span class="muted" style="display:block;">{{ $s->segmentLabel() }}{{ $s->online_only ? ' · só online' : ($s->neighborhood ? ' · '.$s->neighborhood : '') }}</span>
                        @if ($score = $scores[$s->organization_id] ?? null)<span class="muted" style="display:block;">Nota {{ $score['average'] }} de 5 ({{ $score['count'] }})</span>@endif
                        @if ($s->isOpenNow() !== null)<span class="muted" style="display:block;">{{ $s->isOpenNow() ? 'Aberta agora' : 'Fechada agora' }}</span>@endif
                        @if ($s->deliversToday())<span class="tag">Entrega hoje, pedindo até {{ $s->same_day['until'] }}</span>@endif
                    </span>
                </a>
            @endforeach
        </div>
    @endif

    @if ($tiles->isNotEmpty())
        <h2>{{ $filters['q'] !== '' ? 'Produtos' : 'Novidades das lojas' }}</h2>
        <div class="grid">
            @foreach ($tiles as $t)
                <a class="card tile" href="{{ route('commerce.storefront.product', [$t['store']->slug, $t['product']->id, 'via' => 'cidade']) }}">
                    <div class="ph">@if ($t['image'])<img src="{{ $t['image'] }}" alt="{{ $t['product']->name }}" loading="lazy">@else sem foto @endif</div>
                    <div class="info">
                        <div>{{ $t['product']->name }}</div>
                        <div class="price">{{ $t['from'] ? 'a partir de ' : '' }}{{ $money($t['price']) }}</div>
                        @if ($t['sold_out'])<div class="muted">Esgotado</div>@endif
                        <div class="muted">{{ $t['store']->name }}</div>
                    </div>
                </a>
            @endforeach
        </div>
        @if ($filters['q'] !== '')<div style="margin-top:20px;">{{ $tiles->links() }}</div>@endif
    @elseif ($stores->isEmpty())
        <div class="card">Nada encontrado com esse filtro. <a href="{{ route('commerce.city.show', $city) }}">Ver todas as lojas</a></div>
    @endif
    <p style="margin-top:28px;">Precisa levar algo grande ou mandar uma encomenda? <a href="{{ route('commerce.city.couriers', $city) }}">Veja quem faz entregas e fretes em {{ $cityLabel }}</a></p>
</x-storefront::city-layout>
