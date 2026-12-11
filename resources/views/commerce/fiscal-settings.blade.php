<x-core::layout title="Nota fiscal" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>

    @include('commerce.status')

    <div class="card stack">
        <p style="margin:0;">O Foxy emite a <strong>NF-e</strong> dos pedidos por um <strong>provedor fiscal</strong>, com o certificado digital A1 da sua empresa. Antes de ligar:</p>
        <ol style="margin:0;padding-left:20px;line-height:1.8;">
            <li>Crie a conta no provedor (Focus NFe), cadastre a empresa (razão social, endereço, inscrição estadual) e envie o certificado A1.</li>
            <li>Copie o <strong>token</strong> da empresa no painel do provedor e cole aqui.</li>
            <li>Teste em <strong>Homologação</strong> (nota sem valor fiscal). Quando estiver certo, mude para Produção.</li>
            <li>Confira com o seu contador o CSOSN, o CST de PIS/COFINS e os CFOP abaixo, e o NCM de cada produto.</li>
        </ol>
        @if ($settings->exists && $settings->problems())<div class="alert error" style="margin:0;">Para emitir, falta: {{ implode(', ', $settings->problems()) }}.</div>@elseif ($settings->exists)<div class="alert success" style="margin:0;">Pronto para emitir em {{ $settings->environment === 'producao' ? 'Produção' : 'Homologação (teste)' }}.</div>@endif
    </div>

    <form method="POST" action="{{ route('commerce.fiscal.settings.update') }}" class="card form-grid" style="margin-top:16px;align-items:end;">
        @csrf
        <div><label for="provider">Provedor</label><select id="provider" name="provider">@foreach (\App\Commerce\Fiscal\FiscalSettings::PROVIDERS as $k => $l)<option value="{{ $k }}" @selected(old('provider', $settings->provider ?? 'focusnfe') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="environment">Ambiente</label><select id="environment" name="environment">@foreach (\App\Commerce\Fiscal\FiscalSettings::ENVIRONMENTS as $k => $l)<option value="{{ $k }}" @selected(old('environment', $settings->environment ?? 'homologacao') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div style="grid-column:span 2;"><label for="token">Token do provedor</label><input id="token" name="token" type="password" autocomplete="off" placeholder="{{ $settings->token ? 'guardado — preencha só para trocar' : 'cole o token da empresa' }}"></div>
        <div><label for="cnpj">CNPJ da loja</label><input id="cnpj" name="cnpj" inputmode="numeric" value="{{ old('cnpj', $settings->cnpj) }}" required></div>
        <div><label for="state">UF da loja</label><input id="state" name="state" maxlength="2" value="{{ old('state', $settings->state) }}" required style="text-transform:uppercase;"></div>
        <div><label for="regime">Regime</label><select id="regime" disabled><option>Simples Nacional / MEI</option></select><div class="helper">Lucro Presumido ou Real: fale com o suporte.</div></div>
        <div><label for="csosn">CSOSN (ICMS)</label><input id="csosn" name="csosn" maxlength="3" value="{{ old('csosn', $settings->csosn ?? '102') }}" required><div class="helper">102 = sem permissão de crédito (o mais comum).</div></div>
        <div><label for="pis">CST de PIS/COFINS</label><input id="pis" name="pis_cofins_cst" maxlength="2" value="{{ old('pis_cofins_cst', $settings->pis_cofins_cst ?? '07') }}" required></div>
        <div><label for="cfop_inside">CFOP dentro do estado</label><input id="cfop_inside" name="cfop_inside" maxlength="4" value="{{ old('cfop_inside', $settings->cfop_inside ?? '5102') }}" required></div>
        <div><label for="cfop_outside">CFOP para outro estado</label><input id="cfop_outside" name="cfop_outside" maxlength="4" value="{{ old('cfop_outside', $settings->cfop_outside ?? '6102') }}" required></div>
        <div style="grid-column:span 2;"><label for="nature">Natureza da operação</label><input id="nature" name="nature" maxlength="60" value="{{ old('nature', $settings->nature ?? 'Venda de mercadoria') }}" required></div>
        <div style="grid-column:1/-1;"><label style="display:flex;gap:8px;align-items:center;font-weight:600;"><input type="checkbox" name="send_to_channel" value="1" style="width:auto;" @checked(old('send_to_channel', $settings->exists ? $settings->send_to_channel : true))> Mandar a nota autorizada ao marketplace do pedido (Mercado Livre)</label></div>
        <div><button type="submit">Salvar</button></div>
    </form>
</x-core::layout>
