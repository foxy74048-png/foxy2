{{-- Escolha da entrega: lista curta em botões; com muitos bairros vira uma lista de seleção. --}}
@php
    $options = $store->deliveryOptions();
    $money = fn ($c) => \App\Commerce\Catalog\Money::format($c);
    $text = fn ($o) => $o['label'].' — '.($o['fee_cents'] ? $money($o['fee_cents']) : 'grátis').($o['min_cents'] ? ' (pedido mínimo '.$money($o['min_cents']).')' : '');
    $chosen = $chosen ?? array_key_first($options);
@endphp
@if (count($options) > 5)
    <select name="{{ $field }}" aria-label="Entrega">@foreach ($options as $key => $o)<option value="{{ $key }}" @selected($chosen === $key)>{{ $text($o) }}</option>@endforeach</select>
@else
    @foreach ($options as $key => $o)
        <label style="font-weight:400;display:flex;gap:8px;align-items:flex-start;margin:6px 0;">
            <input type="radio" name="{{ $field }}" value="{{ $key }}" style="width:auto;margin-top:4px;" @checked($chosen === $key)>
            <span>{{ $text($o) }}@if ($o['detail'])<br><span class="muted">{{ $o['detail'] }}</span>@endif</span>
        </label>
    @endforeach
@endif
