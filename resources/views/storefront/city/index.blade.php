<x-storefront::city-layout title="Commerce da Cidade: compre das lojas da sua cidade" description="Veja as lojas da sua cidade num lugar só e peça para receber em casa.">
    <h1>Compre das lojas da sua cidade, sem sair de casa</h1>
    <p class="muted">Escolha a cidade para ver as lojas e os produtos.</p>
    @if (session('status'))<div class="card" role="status" style="margin-bottom:16px;">{{ session('status') }}</div>@endif
    @if ($cities->isNotEmpty())@include('storefront.city._near', ['city' => null, 'place' => null])@endif
    @if ($cities->isEmpty() && ! $opening)
        <div class="card">Estamos reunindo as primeiras lojas. Tem uma loja? <a href="{{ route('commerce.city.merchants') }}">Veja como participar</a>.</div>
    @else
        <div class="stores">
            @foreach ($cities as $slug => $c)
                <a class="card" href="{{ route('commerce.city.show', $slug) }}"><strong>{{ $c['name'] }}</strong><div class="muted">{{ $c['count'] }} {{ $c['count'] === 1 ? 'loja' : 'lojas' }}</div></a>
            @endforeach
            @foreach ($opening as $slug => $name)<a class="card" href="{{ route('commerce.city.show', $slug) }}"><strong>{{ $name }}</strong><div class="muted">em breve</div></a>@endforeach
        </div>
    @endif
</x-storefront::city-layout>
