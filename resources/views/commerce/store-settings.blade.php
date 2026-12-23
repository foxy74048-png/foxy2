<x-core::layout title="Loja própria" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>
    @php($d = $settings->delivery ?? [])
    @php($url = route('commerce.storefront.home', $settings->slug))

    @include('commerce.status')
    @include('commerce._setup')

    <div class="card" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;">
        <div>
            <h3 style="margin:0;">{{ $settings->isPublished() ? ($settings->isCatalog() ? 'Seu catálogo está no ar' : 'Sua loja está no ar') : 'Sua loja ainda não está publicada' }}</h3>
            <div class="helper">Endereço: <a href="{{ $url }}" target="_blank" rel="noopener">{{ $url }}</a></div>
            @if ($settings->isPublished())
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;">
                    <a class="button secondary" href="https://wa.me/?text={{ rawurlencode(($settings->isCatalog() ? 'Veja o catálogo da ' : 'Conheça a loja da ').$settings->name.":\n".$url) }}" target="_blank" rel="noopener">Compartilhar no WhatsApp</a>
                    <a class="button secondary" href="{{ $url }}" data-copy="{{ $url }}" onclick="if (navigator.clipboard) { event.preventDefault(); navigator.clipboard.writeText(this.dataset.copy); this.textContent = 'Link copiado'; }">Copiar link</a>
                    <a class="button secondary" href="{{ route('commerce.store.poster') }}" target="_blank" rel="noopener">Cartaz com QR Code</a>
                </div>
            @endif
        </div>
        <form method="POST" action="{{ route('commerce.store.publish') }}">
            @csrf
            <input type="hidden" name="publish" value="{{ $settings->isPublished() ? 0 : 1 }}">
            <button type="submit" @class(['secondary' => $settings->isPublished()])>{{ $settings->isPublished() ? 'Tirar do ar' : 'Publicar loja' }}</button>
        </form>
    </div>

    <form method="POST" action="{{ route('commerce.store.settings.update') }}" enctype="multipart/form-data" class="stack" style="margin-top:16px;">
        @csrf
        <div class="card stack">
            <h3 style="margin:0;">Como a loja funciona</h3>
            @php($mode = old('mode', $settings->mode ?? 'loja'))
            <label style="display:flex;gap:10px;align-items:flex-start;font-weight:400;"><input type="radio" name="mode" value="catalogo" style="width:auto;margin-top:4px;" @checked($mode === 'catalogo')><span><b>Só catálogo (pedido pelo WhatsApp)</b><br><span class="helper">A cliente vê fotos, preços, cores e tamanhos disponíveis e toca em "Pedir pelo WhatsApp": abre a conversa com você com o pedido escrito. Sem carrinho e sem Pix no site. Para publicar, basta o WhatsApp da loja.</span></span></label>
            <label style="display:flex;gap:10px;align-items:flex-start;font-weight:400;"><input type="radio" name="mode" value="loja" style="width:auto;margin-top:4px;" @checked($mode === 'loja')><span><b>Loja com carrinho</b><br><span class="helper">A cliente monta o carrinho, escolhe a entrega e recebe o Pix com o valor; as peças ficam reservadas. Precisa do Pix e de uma forma de entrega.</span></span></label>
            <label style="display:flex;gap:10px;align-items:center;font-weight:400;"><input type="hidden" name="hide_sold_out" value="0"><input type="checkbox" name="hide_sold_out" value="1" style="width:auto;" @checked(old('hide_sold_out', $settings->hide_sold_out))> Mostrar só o que tem disponível (esconder o que esgotou)</label>
        </div>

        <div class="card form-grid" id="contato">
            <div style="grid-column: 1 / -1;"><h3 style="margin:0;">Vitrine</h3></div>
            <div><label for="name">Nome da loja</label><input id="name" name="name" value="{{ old('name', $settings->name) }}" required maxlength="80"></div>
            <div><label for="whatsapp">WhatsApp da loja</label><input id="whatsapp" name="whatsapp" value="{{ old('whatsapp', $settings->whatsapp) }}" maxlength="30" placeholder="11 99999-9999"><div class="helper">As clientes mandam o pedido para este número.</div></div>
            <div><label for="primary_color">Cor da loja</label><input id="primary_color" type="color" name="primary_color" value="{{ old('primary_color', $settings->color()) }}" style="height:44px;"></div>
            <div>
                <label for="logo">Logo</label>
                <input id="logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp">
                @if ($settings->logo)<img src="{{ $settings->logo->url() }}" alt="" style="height:40px;margin-top:6px;">@endif
            </div>
            <div style="grid-column: 1 / -1;"><label for="about">Sobre a loja (aparece no rodapé)</label><textarea id="about" name="about" rows="2" maxlength="2000">{{ old('about', $settings->about) }}</textarea></div>
        </div>

        <div class="card form-grid" id="pix">
            <div style="grid-column: 1 / -1;">
                <h3 style="margin:0;">Pagamento por Pix (direto na sua conta)</h3>
                <p class="helper" style="margin:4px 0 0;">Usado na loja com carrinho. No modo catálogo é opcional.</p>
                <p class="helper" style="margin:4px 0 0;">O comprador vê o Pix copia e cola e o QR com o valor do pedido. O dinheiro cai na sua conta; você confirma o pagamento no pedido. A Foxy não recebe nem guarda pagamentos.</p>
            </div>
            <div><label for="pix_key">Chave Pix</label><input id="pix_key" name="pix_key" value="{{ old('pix_key', $settings->pix_key) }}" maxlength="77" placeholder="CNPJ, e-mail, celular ou chave aleatória"></div>
            <div><label for="pix_name">Nome do recebedor (até 25)</label><input id="pix_name" name="pix_name" value="{{ old('pix_name', $settings->pix_name) }}" maxlength="25"></div>
            <div><label for="pix_city">Cidade do recebedor (até 15)</label><input id="pix_city" name="pix_city" value="{{ old('pix_city', $settings->pix_city) }}" maxlength="15"></div>
            <div style="grid-column: 1 / -1;"><label for="payment_instructions">Instruções de pagamento (opcional)</label><textarea id="payment_instructions" name="payment_instructions" rows="2" maxlength="1000" placeholder="Ex.: envie o comprovante pelo WhatsApp.">{{ old('payment_instructions', $settings->payment_instructions) }}</textarea></div>
        </div>

        <div class="card form-grid" id="entrega">
            <div style="grid-column: 1 / -1;"><h3 style="margin:0;">Entrega</h3><p class="helper" style="margin:4px 0 0;">Usado na loja com carrinho. No modo catálogo você combina pelo WhatsApp.</p></div>
            <div style="grid-column: 1 / -1;display:grid;gap:12px;align-items:start;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));">
                <div class="stack">
                    <label style="display:flex;gap:8px;align-items:center;"><input type="hidden" name="delivery[pickup]" value="0"><input type="checkbox" name="delivery[pickup]" value="1" style="width:auto;" @checked(old('delivery.pickup', $d['pickup'] ?? false))> Retirar na loja</label>
                    <input name="delivery[pickup_address]" value="{{ old('delivery.pickup_address', $d['pickup_address'] ?? '') }}" maxlength="255" placeholder="Endereço e horário de retirada">
                </div>
                <div class="stack">
                    <label style="display:flex;gap:8px;align-items:center;"><input type="hidden" name="delivery[local]" value="0"><input type="checkbox" name="delivery[local]" value="1" style="width:auto;" @checked(old('delivery.local', $d['local'] ?? false))> Entrega local</label>
                    <input name="delivery[local_fee]" value="{{ old('delivery.local_fee', \App\Commerce\Catalog\Money::input($d['local_fee_cents'] ?? null)) }}" inputmode="decimal" placeholder="Taxa (R$)">
                    <input name="delivery[local_area]" value="{{ old('delivery.local_area', $d['local_area'] ?? '') }}" maxlength="255" placeholder="Bairros/cidades atendidos">
                    <label for="local_min" style="margin:0;">Pedido mínimo (opcional)</label>
                    <input id="local_min" name="delivery[local_min]" value="{{ old('delivery.local_min', ($d['local_min_cents'] ?? 0) ? \App\Commerce\Catalog\Money::input($d['local_min_cents']) : '') }}" inputmode="decimal" placeholder="R$">
                    @php($zoneText = collect($d['local_zones'] ?? [])->groupBy('fee_cents')->map(fn ($g, $fee) => $g->pluck('name')->implode(', ').' = '.\App\Commerce\Catalog\Money::input((int) $fee))->implode("\n"))
                    <label for="local_zones" style="margin:0;">Taxa por bairro (opcional)</label>
                    <textarea id="local_zones" name="delivery[local_zones]" rows="3" maxlength="5000" placeholder="Centro, Vila Cruz = 5,00&#10;Zona Sul = 10,00">{{ old('delivery.local_zones', $zoneText) }}</textarea>
                    <div class="helper">Uma taxa por linha. Preenchido, só entrega nos bairros da lista, e a taxa única acima não vale.</div>
                </div>
                <div class="stack">
                    <label style="display:flex;gap:8px;align-items:center;"><input type="hidden" name="delivery[shipping]" value="0"><input type="checkbox" name="delivery[shipping]" value="1" style="width:auto;" @checked(old('delivery.shipping', $d['shipping'] ?? false))> Envio (Correios/transportadora)</label>
                    <input name="delivery[shipping_fee]" value="{{ old('delivery.shipping_fee', \App\Commerce\Catalog\Money::input($d['shipping_fee_cents'] ?? null)) }}" inputmode="decimal" placeholder="Frete fixo (R$)">
                    <input name="delivery[shipping_note]" value="{{ old('delivery.shipping_note', $d['shipping_note'] ?? '') }}" maxlength="255" placeholder="Ex.: postagem em até 2 dias úteis">
                </div>
            </div>
        </div>

        <div class="card form-grid" id="quem-vende">
            <div style="grid-column: 1 / -1;"><h3 style="margin:0;">Quem vende</h3><p class="helper" style="margin:4px 0 0;">A lei do comércio eletrônico (Decreto 7.962/2013) pede estes dados à vista. Eles ficam públicos no rodapé da loja. Obrigatório para o Commerce da Cidade, mesmo sem ponto físico.</p></div>
            <div><label for="legal_name">Razão social ou nome completo</label><input id="legal_name" name="legal_name" value="{{ old('legal_name', $settings->legal_name) }}" maxlength="150"></div>
            <div><label for="legal_document">CNPJ ou CPF</label><input id="legal_document" name="legal_document" value="{{ old('legal_document', $settings->legal_document) }}" maxlength="20"></div>
            <div><label for="legal_address">Endereço completo</label><input id="legal_address" name="legal_address" value="{{ old('legal_address', $settings->legal_address) }}" maxlength="255"></div>
        </div>

        <div class="card">
            <h3 style="margin:0;">Horário de atendimento</h3>
            <p class="helper" style="margin:4px 0 12px;">Aparece na loja e no catálogo da cidade ("Aberta agora"). Deixe em branco o dia em que não atende. O pedido pode ser feito a qualquer hora.</p>
            <div style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));">
                @foreach (\App\Commerce\Stores\Store::DAYS as $n => $day)
                    <div style="display:flex;gap:6px;align-items:center;"><span style="width:34px;">{{ $day }}</span>
                        <input type="time" name="hours[{{ $n }}][open]" value="{{ old("hours.$n.open", $settings->opening_hours[$n]['open'] ?? '') }}" aria-label="Abre {{ $day }}">
                        <input type="time" name="hours[{{ $n }}][close]" value="{{ old("hours.$n.close", $settings->opening_hours[$n]['close'] ?? '') }}" aria-label="Fecha {{ $day }}"></div>
                @endforeach
            </div>
        </div>

        <div class="card form-grid" id="cidade">
            <div style="grid-column: 1 / -1;">
                <h3 style="margin:0;">Commerce da Cidade</h3>
                <p class="helper" style="margin:4px 0 0;">Um catálogo público com as lojas da sua cidade. Quem mora perto acha seus produtos e pede para receber em casa. O pedido e o pagamento continuam direto com você.</p>
                @if ($settings->city_status === 'approved')
                    <p style="margin:8px 0 0;"><span class="badge success">Aprovada</span> @if ($settings->isPublished())<a href="{{ route('commerce.city.show', $settings->city_slug) }}" target="_blank" rel="noopener">Ver o catálogo de {{ $settings->cityLabel() }}</a>@else Publique a loja para aparecer no catálogo.@endif · {{ $cityOrders }} {{ $cityOrders === 1 ? 'pedido veio' : 'pedidos vieram' }} de lá pelo carrinho.</p>
                @elseif ($settings->city_status === 'pending')
                    <p style="margin:8px 0 0;"><span class="badge">Aguardando aprovação</span> A Foxy confere os dados e libera.@unless ($settings->isPublished()) Enquanto isso, publique a loja.@endunless</p>
                @elseif ($settings->city_status === 'refused')
                    <p style="margin:8px 0 0;"><span class="badge danger">Não aprovada</span> {{ $settings->city_note }} Corrija e salve para pedir de novo.</p>
                @endif
            </div>
            @php($joined = (bool) old('city.join', $settings->city_status !== null))
            @php($sameDay = $settings->same_day ?? [])
            <label style="grid-column: 1 / -1;display:flex;gap:10px;align-items:center;"><input type="hidden" name="city[join]" value="0"><input type="checkbox" name="city[join]" value="1" style="width:auto;" @checked($joined)> Aparecer no Commerce da Cidade</label>
            <div><label for="city_name">Cidade</label><input id="city_name" name="city[name]" value="{{ old('city.name', $settings->city_name) }}" maxlength="80"></div>
            <div><label for="city_state">UF</label><select id="city_state" name="city[state]"><option value="">Escolha</option>@foreach (\App\Commerce\Http\StoreSettingsController::STATES as $uf)<option @selected(old('city.state', $settings->city_state) === $uf)>{{ $uf }}</option>@endforeach</select></div>
            <div><label for="city_segment">Segmento</label><select id="city_segment" name="city[segment]"><option value="">Escolha</option>@foreach (config('commerce.segments') as $k => $l)<option value="{{ $k }}" @selected(old('city.segment', $settings->segment) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="city_neighborhood">Bairro (opcional)</label><input id="city_neighborhood" name="city[neighborhood]" value="{{ old('city.neighborhood', $settings->neighborhood) }}" maxlength="80"></div>
            <div style="grid-column: 1 / -1;">
                <label for="city_location">Lugar no mapa</label>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <input id="city_location" name="city[location]" value="{{ old('city.location', $settings->latitude !== null ? $settings->latitude.', '.$settings->longitude : '') }}" maxlength="500" placeholder="-21.7878, -46.5613" style="flex:1 1 220px;width:auto;">
                    <button type="button" class="secondary" id="here">Estou na loja agora</button>
                </div>
                <div class="helper" id="here-note" role="status">Faz a loja aparecer em "Perto de mim". Toque no botão com o celular dentro da loja, ou cole as coordenadas do Google Maps. Se você vende de casa, guardamos só a região e a distância não aparece.</div>
                <script>
                document.getElementById('here').addEventListener('click', function () {
                    var note = document.getElementById('here-note');
                    if (!navigator.geolocation) { note.textContent = 'Este aparelho não informa a localização. Cole as coordenadas do Google Maps.'; return; }
                    note.textContent = 'Procurando...';
                    navigator.geolocation.getCurrentPosition(function (p) {
                        document.getElementById('city_location').value = p.coords.latitude.toFixed(6) + ', ' + p.coords.longitude.toFixed(6);
                        note.textContent = 'Lugar marcado. Agora toque em "Salvar loja".';
                    }, function () { note.textContent = 'O aparelho não liberou a localização. Permita nas configurações ou cole as coordenadas do Google Maps.'; }, { enableHighAccuracy: true, timeout: 15000 });
                });
                </script>
            </div>
            <label style="grid-column: 1 / -1;display:flex;gap:10px;align-items:center;font-weight:400;"><input type="hidden" name="city[online_only]" value="0"><input type="checkbox" name="city[online_only]" value="1" style="width:auto;" @checked(old('city.online_only', $settings->online_only))> Não tenho ponto físico (aparece como "só online", sem o bairro)</label>
            <div style="grid-column: 1 / -1;" class="stack">
                <label style="display:flex;gap:10px;align-items:center;font-weight:400;"><input type="hidden" name="city[same_day]" value="0"><input type="checkbox" name="city[same_day]" value="1" style="width:auto;" @checked(old('city.same_day', $sameDay !== []))> Entrego no mesmo dia (na loja com carrinho, ligue também a "Entrega local")</label>
                <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;">
                    <label for="same_day_until" style="margin:0;">Pedidos até</label><input id="same_day_until" type="time" name="city[same_day_until]" value="{{ old('city.same_day_until', $sameDay['until'] ?? '15:00') }}" style="width:auto;">
                    @php($days = array_map('intval', (array) old('city.same_day_days', $sameDay['days'] ?? [1, 2, 3, 4, 5])))
                    @foreach (\App\Commerce\Stores\Store::DAYS as $n => $day)<label style="display:flex;gap:4px;align-items:center;margin:0;font-weight:400;"><input type="checkbox" name="city[same_day_days][]" value="{{ $n }}" style="width:auto;" @checked(in_array($n, $days, true))> {{ $day }}</label>@endforeach
                </div>
            </div>
        </div>

        <div><button type="submit">Salvar loja</button></div>
    </form>
</x-core::layout>
