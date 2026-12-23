<x-storefront::city-layout :title="'Lojas de '.$cityLabel.' — Commerce da Cidade'" :description="'Veja as lojas de '.$cityLabel.' num lugar só e peça para receber em casa.'" :city="$city" :q="$filters['q']" :bag="$bagCount">
    @php
        // Buscou "sapato 38": o produto já abre no 38.
        $size = collect(\App\Commerce\City\SearchText::words($filters['q']))->first(fn ($w) => ctype_digit($w));
        $money = fn ($c) => \App\Commerce\Catalog\Money::format($c);
        $link = fn (array $change) => route('commerce.city.show', [$city] + array_filter(array_merge($filters, ['lojas' => null, 'hoje' => $filters['hoje'] ? 1 : null], $change)));
    @endphp
    @if (session('status'))<div class="card" role="status" style="border-color:#2f855a;margin-bottom:16px;">{{ session('status') }}</div>@endif
    @if ($browsing)
        <h1>{{ $filters['q'] !== '' ? 'Busca por "'.$filters['q'].'" em '.$cityLabel : 'Produtos das lojas de '.$cityLabel }}</h1>
    @else
        <section class="hero">
            <h1>As lojas de {{ \Illuminate\Support\Str::beforeLast($cityLabel, ' - ') }} entregam na sua casa</h1>
            <p>Compre de quem é daqui. O dinheiro fica na cidade e as lojas continuam abertas.</p>
            <ul>
                <li><strong>Chega rápido</strong>Toque em "Entrega hoje" para ver quem leva no mesmo dia</li>
                <li><strong>Troca aqui perto</strong>Você fala direto com a loja no WhatsApp</li>
                <li><strong>Pague direto à loja</strong>Pix para quem vendeu, sem intermediário</li>
            </ul>
        </section>
    @endif

    @include('storefront.city._near')
    @if ($unplaced)<p class="muted" style="margin:0 0 12px;">{{ $unplaced === 1 ? '1 loja de '.$cityLabel.' ainda não marcou' : $unplaced.' lojas de '.$cityLabel.' ainda não marcaram' }} o lugar no mapa e só {{ $unplaced === 1 ? 'aparece' : 'aparecem' }} em "Ver a cidade toda".</p>@endif
    <nav class="chips" aria-label="Filtros">
        <a href="{{ $link(['hoje' => $filters['hoje'] ? null : 1]) }}" @class(['on' => $filters['hoje']])>Entrega hoje</a>
        <a href="{{ $link(['segmento' => null]) }}" @class(['on' => ! $filters['segmento']])>Tudo</a>
        @foreach ($segments as $key => $label)<a href="{{ $link(['segmento' => $key]) }}" @class(['on' => $filters['segmento'] === $key])>{{ $label }}</a>@endforeach
    </nav>
    <form class="filters" method="GET" action="{{ route('commerce.city.show', $city) }}">
        @foreach (['q' => $filters['q'], 'segmento' => $filters['segmento'], 'hoje' => $filters['hoje'] ? 1 : null] as $k => $v)@if ($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
        <label>Até R$<input name="ate" value="{{ $filters['ate'] }}" inputmode="decimal" maxlength="12" placeholder="100"></label>
        <label>Ordem<select name="ordem"><option value="">Padrão</option><option value="preco" @selected($filters['ordem'])>Menor preço</option></select></label>
        <button class="btn" type="submit">Aplicar</button>
        @if ($browsing)<a href="{{ route('commerce.city.show', $city) }}">Limpar</a>@endif
    </form>

    @if ($stores->isNotEmpty() && ($filters['q'] !== '' || ! $browsing))
        <h2>Lojas</h2>
        <div class="stores">
            @foreach ($stores as $s)
                <a class="card shop" href="{{ route('commerce.storefront.home', [$s->slug, 'via' => 'cidade']) }}">
                    <span class="store">
                        <span class="logo" style="background: {{ $s->color() }};">@if ($s->logo)<img src="{{ $s->logo->url() }}" alt="">@else{{ mb_strtoupper(mb_substr($s->name, 0, 1)) }}@endif</span>
                        <span>
                            <strong>{{ $s->name }}</strong>
                            <span class="muted" style="display:block;">{{ $s->segmentLabel() }}{{ $s->online_only ? ' · só online' : ($s->neighborhood ? ' · '.$s->neighborhood : '') }}</span>
                            @if ($s->distanceKm !== null)<span style="display:block;font-size:.9rem;font-weight:600;">{{ $s->distanceLabel() }}{{ $s->city_slug !== $city ? ' · '.$s->cityLabel() : '' }}</span>@endif
                            @if ($score = $scores[$s->organization_id] ?? null)<span class="muted" style="display:block;">Nota {{ $score['average'] }} de 5 ({{ $score['count'] }})</span>@endif
                            @if ($s->isOpenNow() !== null)<span class="muted" style="display:block;">{{ $s->isOpenNow() ? 'Aberta agora' : 'Fechada agora' }}</span>@endif
                            @if ($s->deliversToday())<span class="tag">Entrega hoje, pedindo até {{ $s->same_day['until'] }}</span>@endif
                        </span>
                    </span>
                    @if ($pics = $photos->get($s->id))<span class="photos">@foreach ($pics as $t)<img src="{{ $t['image'] }}" alt="{{ $t['product']->name }}" loading="lazy">@endforeach</span>@endif
                </a>
            @endforeach
        </div>
        @if ($shopCount > $stores->count())<p><a href="{{ $link(['lojas' => 1]) }}">Ver todas as {{ $shopCount }} lojas</a></p>@endif
    @endif

    @if ($tiles->isNotEmpty())
        <h2>{{ $browsing ? 'Produtos' : 'Novidades das lojas' }}</h2>
        <div class="grid">
            @foreach ($tiles as $t)
                <a class="card tile" href="{{ route('commerce.storefront.product', array_filter([$t['store']->slug, $t['product']->id, 'via' => 'cidade', 'tam' => $size])) }}">
                    <div class="ph">@if ($t['image'])<img src="{{ $t['image'] }}" alt="{{ $t['product']->name }}" loading="lazy">@else sem foto @endif</div>
                    <div class="info">
                        <div>{{ $t['product']->name }}</div>
                        <div class="price">{{ $t['from'] ? 'a partir de ' : '' }}{{ $money($t['price']) }}</div>
                        @if ($t['sold_out'])<div class="muted">Esgotado</div>@endif
                        <div class="muted">{{ $t['store']->name }}{{ $t['store']->distanceLabel() ? ' · '.$t['store']->distanceLabel() : '' }}</div>
                        @if (! $t['sold_out'] && $t['store']->deliversToday())<span class="tag">Entrega hoje</span>@endif
                    </div>
                </a>
            @endforeach
        </div>
        @if ($browsing)<div style="margin-top:20px;">{{ $tiles->links() }}</div>@endif
    @elseif ($browsing || $stores->isEmpty())
        @if ($mayHave->isNotEmpty())
            <div class="card" style="margin-top:16px;"><strong>Ninguém cadastrou "{{ $filters['q'] }}" ainda, mas estas lojas podem ter:</strong>
                <ul style="margin:8px 0 0;padding-left:20px;">@foreach ($mayHave as $s)<li><a href="{{ $s->whatsappLink('Oi! Vi a sua loja no Commerce da Cidade. Você tem '.$filters['q'].'?') ?? route('commerce.storefront.home', [$s->slug, 'via' => 'cidade']) }}" target="_blank" rel="noopener">Perguntar para {{ $s->name }}</a> <span class="muted">{{ $s->segmentLabel() }}{{ $s->distanceLabel() ? ' · '.$s->distanceLabel() : '' }}</span></li>@endforeach</ul></div>
        @endif
        @if ($place && $mayHave->isEmpty())<div class="card" style="margin-top:16px;">Nenhum resultado a até {{ $place->km }} km de você. Aumente a distância ali em cima ou toque em "Ver a cidade toda".</div>@endif
        @if ($mayHave->isEmpty())<div class="card" style="margin-top:16px;">Nada encontrado com esse filtro. <a href="{{ route('commerce.city.show', $city) }}">Ver todas as lojas</a></div>@endif
    @endif

    <div class="card ask">
        <div><strong>Não achou, ou tem uma lista?</strong><div class="muted">Mande para todas as lojas de uma vez. Quem tiver chama você no WhatsApp.</div></div>
        <a class="btn" href="{{ route('commerce.city.request', array_filter([$city, 'item' => $filters['q']])) }}">Pedir às lojas</a>
    </div>
    <p style="margin-top:20px;">Precisa levar algo grande ou mandar uma encomenda? <a href="{{ route('commerce.city.couriers', $city) }}">Veja quem faz entregas e fretes em {{ $cityLabel }}</a></p>
</x-storefront::city-layout>
