<x-storefront::city-layout title="Seu pedido às lojas" description="Acompanhe o seu pedido às lojas da cidade." :city="$cityRequest->city_slug" noindex>
    @if (session('status'))<div class="card" role="status" style="border-color:#2f855a;margin-bottom:16px;">{{ session('status') }}</div>@endif
    @php($count = count($cityRequest->answered_by ?? []))
    <h1>Seu pedido às lojas</h1>
    <div class="card" style="white-space:pre-line;overflow-wrap:anywhere;max-width:680px;">{{ $cityRequest->item }}</div>
    <p>{{ $count === 0 ? 'Nenhuma loja respondeu ainda.' : ($count === 1 ? '1 loja abriu conversa com você.' : $count.' lojas abriram conversa com você.') }}
        {{ $cityRequest->expires_at->isPast() ? 'O pedido venceu e as lojas não veem mais.' : 'As lojas veem o pedido até '.$cityRequest->expires_at->timezone('America/Sao_Paulo')->format('d/m').'.' }}</p>
    <p class="muted">Guarde o endereço desta página para acompanhar ou apagar o pedido.</p>
    <form method="POST" action="{{ \Illuminate\Support\Facades\URL::signedRoute('commerce.city.request.destroy', ['cityRequest' => $cityRequest->id]) }}" style="display:flex;gap:10px;flex-wrap:wrap;">@csrf
        <a class="btn" href="{{ route('commerce.city.show', $cityRequest->city_slug) }}">Ver as lojas</a>
        <button type="submit" class="btn" style="background:#fff;color:#9b2c2c;border:1px solid var(--line);">Já achei, apagar o pedido</button></form>
</x-storefront::city-layout>
