<x-storefront::layout :title="'Pedido #'.$order->number">
    @php($money = fn ($c) => \App\Commerce\Catalog\Money::format($c))
    <h1 style="margin-top:0;">Pedido #{{ $order->number }}</h1>
    <p class="muted">Situação: <strong>{{ $order->statusLabel() }}</strong></p>

    @foreach ($order->returns->whereNotIn('status', ['undone']) as $r)
        <div class="card" style="margin-bottom:16px;">
            <h3 style="margin:0 0 6px;">Devolução: {{ mb_strtolower($r->statusLabel()) }}</h3>
            <p style="margin:0;">{{ $r->kindLabel() }}. {{ $r->origin === 'buyer' ? 'Recebemos o seu pedido' : 'Registrada pela loja' }} em {{ $r->created_at->format('d/m/Y') }} às {{ $r->created_at->format('H:i') }}. Protocolo <strong>{{ $r->protocol() }}</strong>.</p>
            @if ($r->status === 'requested')<p style="margin:8px 0 0;">A loja vai falar com você para combinar a volta do produto e do dinheiro.</p>@endif
            @if ($r->status === 'done' && $r->refund_cents)<p style="margin:8px 0 0;">Valor: <strong>{{ $money($r->refund_cents) }}</strong>. {{ $r->moneyLabel() }}.</p>@endif
            @if ($r->answer)<p style="margin:8px 0 0;white-space:pre-line;overflow-wrap:anywhere;">A loja respondeu: {{ $r->answer }}</p>@endif
            @if ($r->status === 'refused')<p class="muted" style="margin:8px 0 0;">Não concorda? Fale com a loja. Você também pode procurar o Procon da sua cidade.</p>@endif
        </div>
    @endforeach

    @if ($reviewUrl && ! $order->isFullyReturned() && ! $review?->hidden_at)
        <form method="POST" action="{{ $reviewUrl }}" class="card" style="margin-bottom:24px;display:grid;gap:12px;">
            @csrf
            <h3 style="margin:0;">{{ $review ? 'Sua avaliação' : 'Como foi comprar aqui?' }}</h3>
            <div><label for="rating">Nota</label><select id="rating" name="rating" required><option value="">Escolha</option>@foreach ([5 => '5, ótimo', 4 => '4, bom', 3 => '3, regular', 2 => '2, ruim', 1 => '1, péssimo'] as $n => $l)<option value="{{ $n }}" @selected((int) old('rating', $review?->rating) === $n)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="comment">Comentário (opcional)</label><textarea id="comment" name="comment" rows="2" maxlength="1000">{{ old('comment', $review?->comment) }}</textarea></div>
            <div><button class="btn" type="submit">{{ $review ? 'Mudar avaliação' : 'Enviar avaliação' }}</button></div>
            <p class="muted" style="margin:0;">Aparece na página da loja só com o seu primeiro nome.</p>
        </form>
    @endif

    <div class="two">
        <div class="card">
            @if ($pix)
                <h3 style="margin-top:0;">Pague com Pix</h3>
                <p>Valor: <span class="price">{{ $money($order->total_cents) }}</span></p>
                <img src="{{ $qr }}" alt="QR Code do Pix" style="width:220px;height:220px;display:block;margin:8px 0;">
                <label for="pix">Pix copia e cola</label>
                <textarea id="pix" rows="3" readonly onclick="this.select()">{{ $pix }}</textarea>
                <button class="btn ghost" type="button" style="margin-top:8px;" onclick="navigator.clipboard.writeText(document.getElementById('pix').value).then(() => this.textContent = 'Copiado!')">Copiar código</button>
                @if ($store->payment_instructions)<p style="white-space:pre-line;">{{ $store->payment_instructions }}</p>@endif
                <p class="muted">As peças ficam reservadas até {{ $order->reserved_until?->format('d/m H:i') }}. A loja confirma o pagamento e segue com o pedido.</p>
            @elseif ($order->status === 'awaiting_payment')
                <h3 style="margin-top:0;">Pagamento</h3>
                <p>A loja vai combinar o pagamento com você pelo WhatsApp.</p>
            @elseif ($order->status === 'canceled')
                <h3 style="margin-top:0;">Pedido cancelado</h3>
                <p>Não faça o Pix deste pedido.</p>
            @else
                <h3 style="margin-top:0;">Obrigado!</h3>
                <p>O pagamento já foi confirmado pela loja.</p>
            @endif
            @if ($whatsapp)<a class="btn" href="{{ $whatsapp }}" target="_blank" rel="noopener" style="margin-top:8px;">Enviar pedido pelo WhatsApp</a>@endif
        </div>

        <div class="card">
            <h3 style="margin-top:0;">Itens</h3>
            <table>
                @foreach ($order->items as $i)<tr><td>{{ $i->quantity }}× {{ $i->name }}</td><td style="text-align:right;white-space:nowrap;">{{ $money($i->total_cents) }}</td></tr>@endforeach
                @if ($order->shipping_cents)<tr><td>Entrega</td><td style="text-align:right;">{{ $money($order->shipping_cents) }}</td></tr>@endif
                <tr><td><strong>Total</strong></td><td style="text-align:right;"><strong>{{ $money($order->total_cents) }}</strong></td></tr>
            </table>
            <p class="muted" style="white-space:pre-line;">{{ $order->notes }}</p>
        </div>
    </div>

    @php($signed = fn (string $route) => \Illuminate\Support\Facades\URL::signedRoute($route, ['slug' => $store->slug, 'order' => $order->id]))
    @if ($order->status === 'awaiting_payment')
        <details class="card" style="margin-top:24px;" @if ($errors->has('unpaid')) open @endif><summary style="cursor:pointer;">Mudei de ideia, quero cancelar</summary>
            <form method="POST" action="{{ $signed('commerce.storefront.order.cancel') }}" style="display:grid;gap:12px;margin-top:12px;">@csrf
                <label style="font-weight:400;display:flex;gap:8px;align-items:flex-start;"><input type="checkbox" name="unpaid" value="1" required style="width:auto;margin-top:5px;"> Ainda não paguei este pedido</label>
                <div><button class="btn ghost" type="submit">Cancelar o pedido</button></div>
                <p class="muted" style="margin:0;">Já pagou? Não cancele por aqui. Fale com a loja no WhatsApp.</p>
            </form></details>
    @elseif ($returnKinds)
        <details class="card" style="margin-top:24px;" @if ($errors->hasAny(['kind', 'reason', 'pix_key'])) open @endif><summary style="cursor:pointer;">Desistir da compra ou avisar um defeito</summary>
            <form method="POST" action="{{ $signed('commerce.storefront.order.return') }}" style="display:grid;gap:14px;margin-top:12px;">@csrf
                <div><label for="kind">O que aconteceu</label><select id="kind" name="kind" required>@foreach ($returnKinds as $k => $l)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $k === 'arrependimento' ? 'Desisti da compra (até 7 dias depois de receber)' : 'Veio com defeito ou errado' }}</option>@endforeach</select></div>
                <div><label for="reason">Conte para a loja</label><textarea id="reason" name="reason" rows="3" maxlength="1000">{{ old('reason') }}</textarea><span class="muted">Na desistência, não precisa explicar.</span></div>
                <div><label for="pix_key">Sua chave Pix, para receber o dinheiro de volta (opcional)</label><input id="pix_key" name="pix_key" value="{{ old('pix_key') }}" maxlength="140" autocomplete="off"></div>
                <div><button class="btn" type="submit">Pedir devolução</button></div>
            </form></details>
    @endif
</x-storefront::layout>
