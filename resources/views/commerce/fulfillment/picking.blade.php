<x-commerce-print title="Lista de separação">
    <h1>Lista de separação · {{ $store?->name }}</h1>
    <div class="muted">{{ now()->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }} · {{ $orders->count() }} pedido(s) · {{ $lines->sum('quantity') }} peça(s)</div>

    <h2>Peças (cada uma uma vez, com a quantidade somada)</h2>
    <table>
        <thead><tr><th></th><th style="text-align:right;">Qtd.</th><th>Peça</th><th>SKU</th><th>Código de barras</th><th>Pedidos</th></tr></thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td><span class="box"></span></td>
                    <td style="text-align:right;"><strong>{{ $line['quantity'] }}</strong></td>
                    <td>{{ $line['name'] }}</td>
                    <td>{{ $line['sku'] }}</td>
                    <td>{{ $line['gtin'] ?? '—' }}</td>
                    <td>{{ collect($line['orders'])->map(fn ($n) => '#'.$n)->implode(', ') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Por pedido (para montar cada caixa)</h2>
    @foreach ($orders as $order)
        <div style="break-inside:avoid;border:1px solid #ccc;border-radius:8px;padding:8px 12px;margin-bottom:8px;">
            <strong>#{{ $order->number }}</strong> · {{ $order->channelLabel() }}{{ $order->external_id ? ' '.$order->external_id : '' }}
            · {{ $order->customer?->name ?? 'sem cliente' }} · {{ $order->shippingLabel() ?? 'envio não informado' }}
            @if ($order->ship_by) · sair até {{ $order->ship_by->format('d/m H:i') }}@endif
            <ul style="margin:4px 0 0;padding-left:20px;">
                @foreach ($order->items as $item)@continue($item->remaining() === 0)<li>{{ $item->remaining() }}× {{ $item->name }} <span class="muted">({{ $item->sku }})</span></li>@endforeach
            </ul>
            @if ($order->notes)<div class="muted" style="white-space:pre-line;">{{ $order->notes }}</div>@endif
        </div>
    @endforeach
</x-commerce-print>
