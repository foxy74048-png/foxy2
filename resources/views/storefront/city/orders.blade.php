<x-storefront::city-layout title="Seus pedidos — Commerce da Cidade" description="Seus pedidos nas lojas da cidade." :city="$city" noindex>
    <h1>{{ count($orders) === 1 ? 'Pedido feito' : 'Pedidos feitos' }}</h1>
    <p>{{ count($orders) === 1 ? 'Falta pagar o Pix da loja.' : 'Falta pagar o Pix de cada loja.' }} Guarde os links: neles você acompanha o pedido.</p>
    <div class="stores">
        @foreach ($orders as $o)
            <div class="card">
                <strong>{{ $o['store'] }}</strong><div class="muted">Pedido #{{ $o['number'] }}</div>
                <div class="price" style="margin:6px 0 10px;">{{ \App\Commerce\Catalog\Money::format($o['total']) }}</div>
                <a class="btn" href="{{ $o['url'] }}" target="_blank" rel="noopener">Ver o Pix e o pedido</a>
            </div>
        @endforeach
    </div>
</x-storefront::city-layout>
