<x-storefront::city-layout :title="'O que você procura em '.$cityLabel.'?'" :description="'Diga o que você procura e as lojas de '.$cityLabel.' respondem no WhatsApp.'" :city="$city" noindex>
    <h1>Não achou? Peça às lojas de {{ $cityLabel }}</h1>
    <p style="max-width:680px;">Escreva um produto ou a lista toda, como a do material da obra. As lojas do catálogo recebem o pedido, e quem tiver chama você no WhatsApp. É grátis e você não precisa comprar.</p>
    @if ($errors->any())<div class="card" role="alert" style="border-color:#c53030;margin-bottom:16px;max-width:680px;">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ route('commerce.city.request.store', $city) }}" class="card" style="max-width:680px;display:grid;gap:14px;">
        @csrf
        <label>O que você procura<textarea name="item" required minlength="3" maxlength="1000" rows="4" placeholder="Um produto ou uma lista. Ex.:&#10;10 sacos de cimento&#10;2 latas de tinta branca&#10;1 torneira de cozinha">{{ old('item', $item) }}</textarea></label>
        <label>Tipo de loja (opcional)<select name="segment"><option value="">Não sei</option>@foreach (config('commerce.segments') as $k => $l)<option value="{{ $k }}" @selected(old('segment') === $k)>{{ $l }}</option>@endforeach</select></label>
        <label>Seu bairro (opcional)<input name="neighborhood" value="{{ old('neighborhood') }}" maxlength="80"></label>
        <label>Seu nome<input name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name"></label>
        <label>Seu WhatsApp com DDD<input name="whatsapp" value="{{ old('whatsapp') }}" required maxlength="20" inputmode="tel" autocomplete="tel"></label>
        <label style="display:flex;gap:8px;align-items:flex-start;"><input type="checkbox" name="terms" value="1" required style="width:auto;margin-top:5px;" @checked(old('terms'))> Aceito que as lojas aprovadas de {{ $cityLabel }} me chamem no WhatsApp sobre este pedido.</label>
        <p class="muted" style="margin:0;">O pedido vale {{ \App\Commerce\City\CityRequest::DAYS }} dias. Você apaga quando quiser, e depois de {{ \App\Commerce\City\CityRequest::KEEP_DAYS }} dias do vencimento ele é apagado sozinho. <a href="{{ route('commerce.city.privacy') }}" target="_blank">Privacidade</a>.</p>
        <div><button class="btn" type="submit">Enviar para as lojas</button></div>
    </form>
</x-storefront::city-layout>
