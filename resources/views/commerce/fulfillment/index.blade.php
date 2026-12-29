<x-core::layout title="Expedição" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>
    <x-slot:actions>@include('commerce.export.buttons')</x-slot:actions>
    @php($stage = $filters['etapa'] ?? null)

    @include('commerce.status')

    @if ($summary['late'] || $summary['today'])
        <div @class(['alert', 'error' => $summary['late'], 'info' => ! $summary['late']]) style="margin-bottom:16px;">
            @if ($summary['late'])<strong>{{ $summary['late'] }} pedido(s) com o prazo de despacho vencido.</strong> O marketplace pode penalizar a reputação: despache primeiro.@endif
            @if ($summary['today']) {{ $summary['today'] }} pedido(s) precisam sair hoje.@endif
        </div>
    @endif

    {{-- Etapas, sempre à vista --}}
    <div class="grid cards">
        <a class="card" href="{{ route('commerce.fulfillment', array_filter(['envio' => $filters['envio'] ?? null, 'canal' => $filters['canal'] ?? null])) }}" style="text-decoration:none;{{ ! $stage ? 'outline:2px solid var(--primary);' : '' }}">
            <div class="muted">Tudo na expedição</div><h2 style="margin:4px 0;">{{ array_sum($summary['stages']) }}</h2>
        </a>
        @foreach (\App\Commerce\Fulfillment\FulfillmentService::STAGES as $key => $label)
            <a class="card" href="{{ route('commerce.fulfillment', array_filter(['etapa' => $key, 'envio' => $filters['envio'] ?? null, 'canal' => $filters['canal'] ?? null])) }}" style="text-decoration:none;{{ $stage === $key ? 'outline:2px solid var(--primary);' : '' }}">
                <div class="muted">{{ $label }}</div><h2 style="margin:4px 0;">{{ $summary['stages'][$key] }}</h2>
            </a>
        @endforeach
    </div>

    <form class="card filters-row" method="GET" action="{{ route('commerce.fulfillment') }}" style="margin-top:16px;">
        @if ($stage)<input type="hidden" name="etapa" value="{{ $stage }}">@endif
        <div>
            <label for="envio">Forma de envio</label>
            <select id="envio" name="envio">
                <option value="">Todas</option>
                @foreach (\App\Commerce\Orders\Order::SHIPPING_METHODS as $key => $label)
                    @continue($key === 'full')
                    <option value="{{ $key }}" @selected(($filters['envio'] ?? '') === $key)>{{ $label }} ({{ $summary['methods'][$key] ?? 0 }})</option>
                @endforeach
                <option value="sem" @selected(($filters['envio'] ?? '') === 'sem')>Sem forma de envio ({{ $summary['methods']['sem'] ?? 0 }})</option>
            </select>
        </div>
        <div>
            <label for="canal">Canal</label>
            <select id="canal" name="canal"><option value="">Todos</option>@foreach (\App\Commerce\Orders\Order::CHANNELS as $key => $label)<option value="{{ $key }}" @selected(($filters['canal'] ?? '') === $key)>{{ $label }}</option>@endforeach</select>
        </div>
        <div class="actions"><button type="submit">Filtrar</button><a class="button secondary" href="{{ route('commerce.fulfillment') }}">Limpar</a></div>
    </form>

    <div class="card" style="margin-top:16px;">
        @if ($orders->isEmpty())
            <div class="empty">Nada para separar ou despachar com esses filtros. Os pedidos pagos aparecem aqui sozinhos.</div>
        @else
            <form method="POST" id="fulfillment-form">
                @csrf
                <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px;align-items:center;">
                    <label style="display:flex;gap:6px;align-items:center;margin:0;"><input type="checkbox" id="check-all"> Marcar todos</label>
                    <button type="submit" formaction="{{ route('commerce.fulfillment.pick') }}">Separar e imprimir a lista</button>
                    <button type="submit" class="secondary" data-get formmethod="get" formaction="{{ route('commerce.fulfillment.picking') }}">Lista de separação</button>
                    <button type="submit" class="secondary" data-get formmethod="get" formaction="{{ route('commerce.fulfillment.labels') }}">Etiquetas</button>
                    <button type="submit" class="secondary" formaction="{{ route('commerce.fulfillment.invoices') }}" onclick="return confirm('Emitir a NF-e dos pedidos marcados que ainda não têm nota?');">Emitir notas</button>
                    <button type="submit" class="secondary" formaction="{{ route('commerce.fulfillment.ship') }}" onclick="return confirm('Marcar os pedidos marcados como enviados?');">Marcar como enviados</button>
                </div>
                <div class="table-wrap"><table>
                    <thead><tr><th></th><th>Nº</th><th>Canal</th><th>Cliente</th><th>Envio</th><th>Prazo</th><th>Etapa</th><th style="text-align:right;">Peças</th><th>Rastreio</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($orders as $o)
                            <tr>
                                <td><input type="checkbox" name="ids[]" value="{{ $o->id }}" class="pick" aria-label="Marcar pedido {{ $o->number }}"></td>
                                <td><a href="{{ route('commerce.orders.show', $o) }}"><strong>#{{ $o->number }}</strong></a></td>
                                <td>{{ $o->channelLabel() }}</td>
                                <td>{{ $o->customer?->name ?? '—' }}</td>
                                <td>{{ $o->shippingLabel() ?? '—' }}</td>
                                <td>
                                    @if ($o->ship_by)
                                        {{ $o->ship_by->format('d/m H:i') }}
                                        @if ($o->isLate())<span class="badge danger">Atrasado</span>@elseif ($o->ship_by->isToday())<span class="badge">Hoje</span>@endif
                                    @else — @endif
                                </td>
                                <td><span @class(['badge', 'success' => $o->fulfillmentStage() === 'despachar'])>{{ \App\Commerce\Fulfillment\FulfillmentService::STAGES[$o->fulfillmentStage()] }}</span></td>
                                <td style="text-align:right;">{{ $o->items->sum(fn ($i) => $i->remaining()) }}</td>
                                <td><input name="tracking[{{ $o->id }}]" value="{{ $o->tracking_code }}" maxlength="60" style="min-width:120px;" aria-label="Rastreio do pedido {{ $o->number }}" placeholder="opcional"></td>
                                <td>@if ($o->fulfillmentStage() !== 'despachar')<a class="button secondary" href="{{ route('commerce.fulfillment.check', $o) }}">Conferir</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </form>
            <div style="margin-top:12px;">{{ $orders->links() }}</div>
            <p class="helper" style="margin-bottom:0;">Como funciona: marque os pedidos › <strong>Separar e imprimir a lista</strong> (cada peça uma vez, com a quantidade somada) › <strong>Conferir</strong> cada pedido com o leitor de código de barras › <strong>Etiquetas</strong> › <strong>Marcar como enviados</strong>. Pedidos do Full não aparecem aqui: o marketplace separa e envia.</p>
        @endif
    </div>

    <script>
    (function () {
        var form = document.getElementById('fulfillment-form');
        if (!form) return;
        document.getElementById('check-all').addEventListener('change', function (e) {
            form.querySelectorAll('input.pick').forEach(function (c) { c.checked = e.target.checked; });
        });
        // Lista e etiquetas abrem por GET (podem ser reabertas e impressas) sem levar o token do formulário na URL.
        form.querySelectorAll('[data-get]').forEach(function (b) {
            b.addEventListener('click', function () {
                form.method = 'GET';
                form.querySelector('[name=_token]').disabled = true;
                form.querySelectorAll('input[name^=tracking]').forEach(function (i) { i.disabled = true; });
                setTimeout(function () {
                    form.method = 'POST';
                    form.querySelector('[name=_token]').disabled = false;
                    form.querySelectorAll('input[name^=tracking]').forEach(function (i) { i.disabled = false; });
                }, 0);
            });
        });
    })();
    </script>
</x-core::layout>
