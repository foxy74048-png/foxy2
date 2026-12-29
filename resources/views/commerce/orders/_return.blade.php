{{-- Devolução: pedidos do comprador, o que já voltou e o formulário para concluir (ReturnService). --}}
@php
    $canReturn = \App\Commerce\Access::allows($currentMembership, 'commerce.orders.cancel');
    $pending = $order->returns->firstWhere('status', 'requested');
    $sold = in_array($order->status, \App\Commerce\Orders\Order::SOLD, true);
    $kinds = \App\Commerce\Returns\OrderReturn::KINDS;
    $byMarketplace = $order->connection_id || $order->payment_method === 'marketplace';
@endphp
@if ($order->returns->isNotEmpty() || ($sold && $canReturn && ! $order->isFullyReturned()))
<div class="card" style="margin-top:16px;" id="devolucao">
    <h3 style="margin-top:0;">Devolução</h3>
    @foreach ($order->returns as $r)
        <div style="border-bottom:1px solid var(--border);padding-bottom:12px;margin-bottom:12px;">
            <strong>{{ $r->kindLabel() }}</strong> <span @class(['badge', 'success' => $r->status === 'done', 'danger' => $r->status === 'requested'])>{{ $r->statusLabel() }}</span>
            <div class="helper">{{ $r->origin === 'buyer' ? 'Pedida pelo cliente' : 'Lançada pela loja' }} em {{ $r->created_at->format('d/m/Y H:i') }} · protocolo {{ $r->protocol() }}</div>
            @if ($r->reason)<div style="white-space:pre-line;overflow-wrap:anywhere;margin-top:6px;">{{ $r->reason }}</div>@endif
            @if ($r->answer)<div style="white-space:pre-line;overflow-wrap:anywhere;margin-top:6px;">Resposta da loja: {{ $r->answer }}</div>@endif
            @if ($r->status === 'done')
                <div style="margin-top:6px;">{{ collect($r->items)->map(fn ($i) => $i['quantity'].'× '.$i['name'].($i['damaged'] ? ' (com defeito)' : ''))->implode(', ') }} · <strong>{{ $money($r->refund_cents) }}</strong> · {{ $r->moneyLabel() }}</div>
            @endif
            @if ($r->pix_key && $canReturn && ($r->status === 'requested' || $r->payable?->isOpen()))<div style="margin-top:6px;">Pix do cliente para devolver: <strong style="overflow-wrap:anywhere;">{{ $r->pix_key }}</strong></div>@endif
            @if ($r->payable?->isOpen() && \App\Commerce\Access::allows($currentMembership, 'commerce.finance.manage'))
                <p style="margin:6px 0 0;">Faça o Pix pelo seu banco e dê baixa em <a href="{{ route('commerce.finance', ['aba' => 'pagar', 'busca' => 'Devolução do pedido #'.$order->number]) }}">Financeiro › A pagar</a>.</p>
            @endif
            @if ($r->status === 'done' && $canReturn && $order->status !== 'canceled')
                <form method="POST" action="{{ route('commerce.returns.undo', $r) }}" style="margin-top:8px;" onsubmit="return confirm('Desfazer esta devolução? A peça sai do estoque de novo e a conta a pagar é cancelada.');">@csrf<button type="submit" class="secondary">Lancei errado, desfazer</button></form>
            @endif
        </div>
    @endforeach

    @if ($pending && ! $canReturn)<p class="helper">Quem conclui a devolução é o dono ou o gerente.</p>@endif
    @if ($sold && $canReturn && ! $order->isFullyReturned())
        <details @if ($pending || $errors->hasAny(['return', 'refund', 'kind', 'returned'])) open @endif>
            <summary style="cursor:pointer;"><strong>{{ $pending ? 'Concluir a devolução' : 'Registrar devolução' }}</strong></summary>
            <form method="POST" action="{{ route('commerce.orders.return', $order) }}" id="return-form" style="display:grid;gap:14px;margin-top:12px;"
                data-shipping="{{ max(0, $order->shipping_cents - $order->returns->where('status', 'done')->sum('shipping_cents')) }}" data-discount="{{ $order->discount_cents }}" data-subtotal="{{ $order->subtotal_cents }}">
                @csrf
                @foreach ($order->items as $i)
                    @continue($i->remaining() === 0)
                    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:end;border-bottom:1px solid var(--border);padding-bottom:12px;">
                        <div style="flex:1 1 180px;min-width:0;"><strong>{{ $i->name }}</strong><div class="helper">{{ $money($i->unit_price_cents) }} cada</div></div>
                        <div style="flex:0 1 150px;"><label for="ret-q-{{ $i->id }}">Quantas voltaram (até {{ $i->remaining() }})</label><input id="ret-q-{{ $i->id }}" type="number" name="returned[{{ $i->id }}][quantity]" min="0" max="{{ $i->remaining() }}" value="{{ old("returned.{$i->id}.quantity", $pending ? $i->remaining() : 0) }}" data-price="{{ $i->unit_price_cents }}"></div>
                        <div style="flex:1 1 200px;"><label for="ret-d-{{ $i->id }}">Como voltou</label><select id="ret-d-{{ $i->id }}" name="returned[{{ $i->id }}][damaged]"><option value="0">Boa, volta para a venda</option><option value="1" @selected(old("returned.{$i->id}.damaged", $pending?->kind === 'defeito' ? '1' : '0') === '1')>Com defeito, não volta</option></select></div>
                    </div>
                @endforeach
                <div class="form-grid" style="align-items:end;">
                    <div><label for="ret-kind">Motivo</label><select id="ret-kind" name="kind">@foreach ($kinds as $k => $l)<option value="{{ $k }}" @selected(old('kind', $pending?->kind) === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div><label for="ret-refund">Valor a devolver (R$)</label><input id="ret-refund" name="refund" inputmode="decimal" value="{{ old('refund') }}" placeholder="calculado"></div>
                    @unless ($byMarketplace)<div><label for="ret-method">Devolvido por</label><select id="ret-method" name="method">@foreach (\App\Commerce\Orders\Order::PAYMENT_METHODS as $k => $l)@continue(in_array($k, ['crediario', 'marketplace'], true))<option value="{{ $k }}" @selected(old('method', $order->payment_method) === $k)>{{ $l }}</option>@endforeach</select></div>@endunless
                </div>
                @if ($order->shipping_cents)<label style="display:flex;gap:8px;align-items:center;font-weight:400;"><input type="checkbox" name="shipping" value="1" style="width:auto;" @checked(old('_token') ? old('shipping') : true)> Devolver também a entrega ({{ $money($order->shipping_cents) }})</label>@endif
                @unless ($byMarketplace)<label style="display:flex;gap:8px;align-items:center;font-weight:400;"><input type="checkbox" name="refunded" value="1" style="width:auto;" @checked(old('refunded'))> Já devolvi o dinheiro</label>@endunless
                <div><label for="ret-reason">{{ $pending ? 'Recado para o cliente (opcional)' : 'Observação (opcional)' }}</label><textarea id="ret-reason" name="reason" rows="2" maxlength="1000">{{ old('reason') }}</textarea></div>
                <p class="helper" style="margin:0;">Na desistência em até {{ \App\Commerce\Returns\ReturnService::REGRET_DAYS }} dias do recebimento, a lei manda devolver tudo o que o cliente pagou, com a entrega.
                    {{ $byMarketplace ? 'O dinheiro deste pedido é acertado pelo marketplace.' : 'Sem marcar "Já devolvi", o valor entra em Financeiro › A pagar. No crediário, abate primeiro as parcelas em aberto.' }}
                    @if ($order->fiscalDocuments->contains(fn ($d) => $d->status === 'authorized')) Este pedido tem nota: veja com o seu contador a nota de devolução.@endif</p>
                <div><button type="submit">Registrar devolução<span data-return-total></span></button></div>
            </form>
            <script>
            (function () {
                var f = document.getElementById('return-form'), out = f.querySelector('[data-return-total]');
                function sync() {
                    var gross = 0; f.querySelectorAll('[data-price]').forEach(function (i) { gross += (parseInt(i.value, 10) || 0) * i.dataset.price; });
                    var cents = Math.round(gross - f.dataset.discount * gross / Math.max(1, f.dataset.subtotal));
                    if (gross && f.shipping && f.shipping.checked) cents += Number(f.dataset.shipping);
                    f.refund.placeholder = (cents / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2 });
                    out.textContent = gross && !f.refund.value ? ' de R$ ' + f.refund.placeholder : '';
                }
                f.addEventListener('input', sync); sync();
            })();
            </script>
        </details>
        @if ($pending)
            <details style="margin-top:12px;"><summary style="cursor:pointer;">Encerrar sem devolução</summary>
                <form method="POST" action="{{ route('commerce.returns.refuse', $pending) }}" style="display:grid;gap:10px;margin-top:10px;">@csrf
                    @if ($pending->kind === 'arrependimento')<div class="alert info" style="margin:0;">O cliente pediu dentro do prazo de desistência. A lei não deixa a loja recusar. Use só se o cliente mudou de ideia.</div>@endif
                    <div><label for="ret-answer">Resposta para o cliente</label><textarea id="ret-answer" name="answer" rows="2" minlength="5" maxlength="1000" required></textarea></div>
                    <div><button type="submit" class="secondary">Encerrar</button></div>
                </form>
            </details>
        @endif
    @endif
</div>
@endif
