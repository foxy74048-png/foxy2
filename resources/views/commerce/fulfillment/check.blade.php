<x-core::layout :title="'Conferir pedido #'.$order->number" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>
    <x-slot:actions><a class="button secondary" href="{{ route('commerce.fulfillment') }}">Voltar à expedição</a></x-slot:actions>

    @include('commerce.status')

    <div class="card">
        <div class="muted">{{ $order->channelLabel() }}{{ $order->external_id ? ' · '.$order->external_id : '' }} · {{ $order->shippingLabel() ?? 'envio não informado' }}{{ $order->ship_by ? ' · sair até '.$order->ship_by->format('d/m H:i') : '' }}</div>
        <h2 style="margin:4px 0;">{{ $order->customer?->name ?? 'Pedido #'.$order->number }}</h2>
        @if ($order->notes)<div class="helper" style="white-space:pre-line;">{{ $order->notes }}</div>@endif
    </div>

    <form method="POST" action="{{ route('commerce.fulfillment.check.confirm', $order) }}" id="check-form" class="card" style="margin-top:16px;">
        @csrf
        <label for="scan">Passe o leitor em cada peça (ou digite o SKU e Enter)</label>
        <input id="scan" autocomplete="off" autofocus placeholder="Código de barras ou SKU" style="font-size:1.2rem;max-width:420px;">
        <div id="scan-msg" class="helper" aria-live="polite" style="min-height:1.4em;"></div>

        <div class="table-wrap" style="margin-top:8px;"><table>
            <thead><tr><th>Peça</th><th>SKU</th><th>Código de barras</th><th style="text-align:right;">Lidas</th></tr></thead>
            <tbody>
                @foreach ($units as $i => $u)
                    <tr data-row="{{ $i }}" data-sku="{{ strtoupper($u['sku']) }}" data-gtin="{{ $u['gtin'] }}" data-qty="{{ $u['quantity'] }}">
                        <td>{{ $u['name'] }}</td><td>{{ $u['sku'] }}</td><td>{{ $u['gtin'] ?? '—' }}</td>
                        <td style="text-align:right;"><strong class="read">0</strong> de {{ $u['quantity'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
        <div id="codes"></div>

        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:12px;">
            <button type="submit" id="done">Conferido: pronto para despachar</button>
            <button type="button" class="secondary" id="reset">Começar de novo</button>
            <button type="submit" class="secondary" name="sem_leitor" value="1" onclick="return confirm('Confirmar que conferiu todas as peças olhando, sem o leitor?');">Conferi sem leitor</button>
        </div>
    </form>

    <script>
    (function () {
        var scan = document.getElementById('scan'), msg = document.getElementById('scan-msg'), codes = document.getElementById('codes');
        var rows = Array.prototype.slice.call(document.querySelectorAll('tr[data-row]'));
        function count(row) { return parseInt(row.querySelector('.read').textContent, 10); }
        function paint() {
            rows.forEach(function (r) {
                var n = count(r), q = parseInt(r.dataset.qty, 10);
                r.style.background = n === q ? 'rgba(21,128,61,.12)' : (n > q ? 'rgba(192,57,43,.12)' : '');
            });
        }
        scan.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            var code = scan.value.trim().toUpperCase();
            scan.value = '';
            if (!code) return;
            var row = rows.find(function (r) { return r.dataset.sku === code || (r.dataset.gtin && r.dataset.gtin === code); });
            if (!row) { msg.textContent = code + ' não é deste pedido.'; msg.style.color = 'var(--danger-text)'; return; }
            var n = count(row) + 1, q = parseInt(row.dataset.qty, 10);
            row.querySelector('.read').textContent = n;
            var input = document.createElement('input'); input.type = 'hidden'; input.name = 'codes[]'; input.value = code; codes.appendChild(input);
            msg.textContent = n > q ? 'Passou do pedido: ' + code + ' (' + n + ' de ' + q + ').' : 'Ok: ' + code + ' (' + n + ' de ' + q + ').';
            msg.style.color = n > q ? 'var(--danger-text)' : 'var(--success-text)';
            paint();
            if (rows.every(function (r) { return count(r) === parseInt(r.dataset.qty, 10); })) { msg.textContent = 'Tudo conferido. Pode fechar a caixa.'; document.getElementById('done').focus(); }
        });
        document.getElementById('reset').addEventListener('click', function () {
            codes.innerHTML = ''; rows.forEach(function (r) { r.querySelector('.read').textContent = '0'; }); paint(); msg.textContent = ''; scan.focus();
        });
    })();
    </script>
</x-core::layout>
