<x-commerce-print title="Etiquetas" css=".label { width: 10cm; min-height: 15cm; border: 1px dashed #999; padding: 12px; margin: 0 0 12px; box-sizing: border-box; page-break-after: always; break-after: page; } .label h3 { margin: 0 0 4px; font-size: 1rem; } .label .big { font-size: 1.15rem; font-weight: 700; } @media print { .label { border: none; margin: 0; } }">
    @foreach ($channelGroups as $group)
        <div class="card no-print" style="margin-bottom:12px;">
            <strong>{{ $group['orders']->count() }} etiqueta(s) do {{ $group['connection']->label() }}</strong> ({{ $group['connection']->name }})
            <div class="helper">Pedidos {{ $group['orders']->map(fn ($o) => '#'.$o->number)->implode(', ') }}. A etiqueta oficial vem do marketplace, num arquivo só.</div>
            <a class="button" style="margin-top:8px;" href="{{ route('commerce.fulfillment.labels.channel', ['connection' => $group['connection']->id, 'ids' => $group['orders']->pluck('id')->all()]) }}">Baixar etiquetas do {{ $group['connection']->label() }}</a>
        </div>
    @endforeach

    @if ($own->isNotEmpty())
        <p class="helper no-print">Etiquetas do Foxy para {{ $own->count() }} pedido(s) sem etiqueta de marketplace (Correios, motoboy, retirada). Tamanho 10×15 cm.</p>
        @foreach ($own as $order)
            <div class="label">
                <h3>DESTINATÁRIO</h3>
                <div class="big">{{ $order->shipping_address['name'] ?? $order->customer?->name ?? '—' }}</div>
                @foreach ($order->addressLines() as $line)<div>{{ $line }}</div>@endforeach
                @if ($order->addressLines() === [] && $order->customer?->city)<div>{{ $order->customer->city }}{{ $order->customer->state ? ' / '.$order->customer->state : '' }}</div>@endif
                @if ($order->shipping_address['phone'] ?? $order->customer?->phone)<div>Tel.: {{ $order->shipping_address['phone'] ?? $order->customer?->phone }}</div>@endif
                <hr>
                <div><strong>Pedido #{{ $order->number }}</strong> · {{ $order->items->sum(fn ($i) => $i->remaining()) }} peça(s)</div>
                <div>{{ $order->shippingLabel() ?? 'Envio' }}{{ $order->tracking_code ? ' · rastreio '.$order->tracking_code : '' }}</div>
                <hr>
                <h3>REMETENTE</h3>
                <div>{{ $store?->name }}</div>
                @if (! empty($store?->delivery['pickup_address']))<div>{{ $store->delivery['pickup_address'] }}</div>@endif
                @if ($store?->whatsapp)<div>WhatsApp: {{ $store->whatsapp }}</div>@endif
            </div>
        @endforeach
    @endif
</x-commerce-print>
