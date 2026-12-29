{{-- Endereço em campos (Storefront\Buyer). $buyer = última compra da visita; $city/$state = sugestão; $askCity = false na sacola da cidade. --}}
@php($v = fn (string $k, ?string $default = '') => old($k, $buyer[$k] ?? $default))
<fieldset style="border:0;padding:0;margin:0;min-width:0;">
    <legend style="font-weight:700;padding:0;margin-bottom:6px;">Endereço de entrega</legend>
    <p class="muted" style="margin:0 0 10px;">Se for retirar na loja, deixe em branco.</p>
    <div style="display:grid;gap:12px;grid-template-columns:repeat(6,minmax(0,1fr));">
        <label style="grid-column:span 4;">Rua<input name="street" value="{{ $v('street') }}" maxlength="120" autocomplete="address-line1"></label>
        <label style="grid-column:span 2;">Número<input name="number" value="{{ $v('number') }}" maxlength="20" placeholder="ou S/N"></label>
        <label style="grid-column:span 3;">Bairro<input name="district" value="{{ $v('district') }}" maxlength="60" autocomplete="address-level3"></label>
        <label style="grid-column:span 3;">Complemento<input name="complement" value="{{ $v('complement') }}" maxlength="60" autocomplete="address-line2" placeholder="opcional"></label>
        @if ($askCity ?? true)
            <label style="grid-column:span 4;">Cidade<input name="city" value="{{ $v('city', $city ?? '') }}" maxlength="60" autocomplete="address-level2"></label>
            <label style="grid-column:span 2;">UF<select name="state" autocomplete="address-level1"><option value=""></option>@foreach (\App\Commerce\Storefront\Buyer::STATES as $uf)<option @selected($v('state', $state ?? '') === $uf)>{{ $uf }}</option>@endforeach</select></label>
        @endif
        <label style="grid-column:span 3;">CEP<input name="zip" value="{{ $v('zip') }}" maxlength="9" inputmode="numeric" autocomplete="postal-code" placeholder="00000-000"></label>
        <label style="grid-column:1/-1;">CPF ou CNPJ (opcional)<input name="document" value="{{ old('document') }}" maxlength="20" autocomplete="off"><span class="muted" style="display:block;font-weight:400;">Só se quiser que saia na nota fiscal.</span></label>
    </div>
</fieldset>
