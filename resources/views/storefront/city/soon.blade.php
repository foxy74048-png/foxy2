<x-storefront::city-layout :title="'Commerce da Cidade em '.$cityLabel" :description="'As lojas de '.$cityLabel.' num lugar só, com entrega em casa. Em breve.'">
    <h1>Em breve, as lojas de {{ $cityLabel }} num lugar só</h1>
    <p>Estamos reunindo as primeiras lojas da cidade.</p>
    <a class="btn" href="{{ route('commerce.city.merchants') }}">Tenho uma loja e quero participar</a>
    <p><a href="{{ route('commerce.city.courier.create') }}">Faço entregas ou fretes e quero me cadastrar</a></p>
</x-storefront::city-layout>
