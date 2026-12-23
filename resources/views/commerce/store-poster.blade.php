<x-commerce-print title="Cartaz da loja" :back="route('commerce.store.settings')" back-label="Voltar à loja" css="@page { size: A4; margin: 0; } .poster { width: 100%; max-width: 21cm; min-height: 27cm; margin: 0 auto; padding: 2cm 1.6cm; box-sizing: border-box; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: space-between; border: 1px solid #ccc; } .poster h1 { font-size: 34pt; line-height: 1.15; margin: 0; } .poster .shop { font-size: 24pt; font-weight: 700; } .poster .qr { width: 9.5cm; max-width: 100%; } .poster p { font-size: 17pt; margin: 6px 0; } .poster .address { font-size: 13pt; overflow-wrap: anywhere; } .poster .bar { width: 100%; height: 10px; -webkit-print-color-adjust: exact; print-color-adjust: exact; } @media print { .poster { border: 0; height: 29.6cm; } }">
    @unless ($store->isPublished())<div class="alert error no-print">A loja ainda não está publicada. Publique antes de colar o cartaz, senão o QR Code não abre.</div>@endunless
    <div class="poster">
        <div class="bar" style="background: {{ $store->color() }};"></div>
        <div>@if ($store->logo)<img src="{{ $store->logo->url() }}" alt="" style="max-height:2.5cm;max-width:8cm;">@endif<div class="shop">{{ $store->name }}</div></div>
        <h1>Compre da nossa loja<br>sem sair de casa</h1>
        <img class="qr" src="{{ $qr }}" alt="QR Code da loja {{ $store->name }}">
        <div>
            <p><strong>Aponte a câmera do celular</strong></p>
            <p>{{ $store->isCatalog() ? 'Escolha e peça pelo WhatsApp' : 'Escolha, pague no Pix e receba' }}{{ ! empty($store->same_day['until']) ? '. Pedindo até '.$store->same_day['until'].', chega no mesmo dia' : '' }}</p>
            <p class="address">{{ preg_replace('#^https?://#', '', $url) }}</p>
            @if ($store->inCity())<p class="address">Também no Commerce da Cidade, com as lojas de {{ $store->cityLabel() }}</p>@endif
        </div>
        <div class="bar" style="background: {{ $store->color() }};"></div>
    </div>
</x-commerce-print>
