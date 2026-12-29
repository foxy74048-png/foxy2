<x-storefront::city-layout title="Faço entregas e fretes — Commerce da Cidade" description="Motoboy, agência de motos, carreto ou frete: cadastre-se para as lojas da cidade chamarem você." :noindex="$courier->exists">
    @if (session('status'))<div class="card" role="status" style="border-color:#2f855a;margin-bottom:16px;">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="card" role="alert" style="border-color:#c53030;margin-bottom:16px;">{{ $errors->first() }}</div>@endif
    @if ($courier->exists)
        <h1>Seu cadastro de entregador</h1>
        <p>Situação: <strong>{{ $courier->paused && $courier->status === 'approved' ? 'Pausado por você' : \App\Commerce\City\Courier::STATUSES[$courier->status] }}</strong>@if ($courier->note). Motivo: {{ $courier->note }} Corrija e salve para pedir de novo.@endif</p>
        <p class="muted">Quem tem o endereço desta página pode mudar o cadastro. Guarde e não compartilhe.</p>
    @else
        <h1>Faz entregas ou fretes? As lojas da cidade precisam de você.</h1>
        <p style="max-width:680px;">Vale para motoboy, agência de motos, carro, van e caminhão. As lojas chamam direto no seu WhatsApp, e você define o preço. O cadastro é grátis, e a Foxy não fica com parte do valor.</p>
    @endif
    <form method="POST" action="{{ $action }}" class="card" style="max-width:680px;display:grid;gap:14px;">
        @csrf
        <label>Cidade<select name="city_slug" required>@foreach ($cities as $k => $l)<option value="{{ $k }}" @selected(old('city_slug', $courier->city_slug) === $k)>{{ $l }}</option>@endforeach</select></label>
        <label>Tipo<select name="kind" required>@foreach (\App\Commerce\City\Courier::KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind', $courier->kind) === $k)>{{ $l }}</option>@endforeach</select></label>
        <label>Nome que aparece para as lojas<input name="name" value="{{ old('name', $courier->name) }}" required maxlength="120"></label>
        <label>CPF ou CNPJ (só a Foxy vê)<input name="document" value="{{ old('document', $courier->document) }}" required maxlength="20"></label>
        <label>WhatsApp com DDD<input name="whatsapp" value="{{ old('whatsapp', $courier->whatsapp) }}" required maxlength="20" inputmode="tel"></label>
        <fieldset style="border:1px solid var(--line);border-radius:10px;display:flex;flex-wrap:wrap;gap:8px 18px;"><legend>Veículos</legend>
            @foreach (\App\Commerce\City\Courier::VEHICLES as $k => $l)<label style="display:flex;gap:6px;align-items:center;"><input type="checkbox" name="vehicles[]" value="{{ $k }}" style="width:auto;" @checked(in_array($k, (array) old('vehicles', $courier->vehicles ?? []), true))> {{ $l }}</label>@endforeach
        </fieldset>
        <label>Onde atende (opcional)<input name="areas" value="{{ old('areas', $courier->areas) }}" maxlength="300" placeholder="Ex.: toda a cidade e região"></label>
        <label>Preço (opcional)<input name="price_note" value="{{ old('price_note', $courier->price_note) }}" maxlength="300" placeholder="Ex.: a partir de R$ 8 no Centro; frete sob consulta"></label>
        <label>Dias e horários (opcional)<input name="hours_note" value="{{ old('hours_note', $courier->hours_note) }}" maxlength="200"></label>
        <label style="display:flex;gap:8px;align-items:flex-start;"><input type="hidden" name="public" value="0"><input type="checkbox" name="public" value="1" style="width:auto;margin-top:5px;" @checked(old('public', $courier->public))> Quero aparecer também para moradores que precisam de frete (nome e WhatsApp ficam públicos)</label>
        @if ($courier->exists)
            <label style="display:flex;gap:8px;align-items:flex-start;"><input type="hidden" name="paused" value="0"><input type="checkbox" name="paused" value="1" style="width:auto;margin-top:5px;" @checked(old('paused', $courier->paused))> Pausar: não quero receber chamados agora</label>
        @else
            <label style="display:flex;gap:8px;align-items:flex-start;"><input type="checkbox" name="terms" value="1" required style="width:auto;margin-top:5px;" @checked(old('terms'))> Declaro que tenho a habilitação, os documentos do veículo e os registros que a lei pede para o meu tipo de serviço, e aceito que as lojas aprovadas da cidade vejam meu nome e WhatsApp para me chamar.</label>
        @endif
        <p class="muted" style="margin:0;">Usamos os dados só para conferir o cadastro e mostrar seu contato. Você pode mudar ou apagar quando quiser. As entregas são combinadas e pagas direto entre você e quem chama; a Foxy não contrata nem define preço, horário ou rota. <a href="{{ route('commerce.city.privacy') }}" target="_blank">Privacidade</a>.</p>
        <div><button class="btn" type="submit">{{ $courier->exists ? 'Salvar' : 'Enviar cadastro' }}</button></div>
    </form>
    @if ($deleteUrl)
        <form method="POST" action="{{ $deleteUrl }}" style="margin-top:16px;" onsubmit="return confirm('Apagar o cadastro de vez?');">@csrf<button type="submit" class="btn" style="background:#fff;color:#9b2c2c;border:1px solid var(--line);">Apagar meu cadastro</button></form>
    @endif
</x-storefront::city-layout>
