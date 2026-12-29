<div data-packs>
    <label for="{{ $id }}">Pacotes extras de {{ $pack['products'] }} produtos</label>
    <input id="{{ $id }}" name="packs" type="number" min="0" max="{{ $pack['max'] }}" step="1" value="{{ $value }}" inputmode="numeric" style="max-width:110px;">
    <p class="helper" style="margin:4px 0 0;">{{ \App\Commerce\Billing\Plans::money($pack['price_cents']) }} por mês cada um. Aumente ou diminua quando quiser, sem trocar de plano.</p>
</div>
