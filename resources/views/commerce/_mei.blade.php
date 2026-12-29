{{-- Relatórios › MEI: receita bruta mês a mês, limite do ano e o relatório mensal pronto. --}}
@php($total = $rows->sum('total'))
@php($percent = $limit ? round($total / $limit * 100, 1) : 0)
@php($keep = array_filter(['aba' => 'mei', 'ano' => $year, 'atividade' => $filters['atividade'] ?? null, 'inicio' => $filters['inicio'] ?? null]))
<form class="card filters-row" method="GET" action="{{ route('commerce.reports') }}">
    <input type="hidden" name="aba" value="mei">
    <div><label for="ano">Ano</label><select id="ano" name="ano">@foreach ($years as $y)<option @selected($y === $year)>{{ $y }}</option>@endforeach</select></div>
    <div><label for="atividade">O que você vende</label><select id="atividade" name="atividade">@foreach (\App\Commerce\Insights\MeiReport::ACTIVITIES as $k => $l)<option value="{{ $k }}" @selected($activity === $k)>{{ $l }}</option>@endforeach</select></div>
    <div><label for="inicio">Abriu o MEI em {{ $year }}?</label><select id="inicio" name="inicio"><option value="">Não, já tinha</option>@foreach ($rows as $r)<option value="{{ $r['month'] }}" @selected((int) ($filters['inicio'] ?? 0) === $r['month'])>Sim, em {{ mb_strtolower($r['label']) }}</option>@endforeach</select></div>
    <div class="actions"><button type="submit">Aplicar</button></div>
</form>
<div class="card" style="margin-top:16px;">
    <div class="section-title"><h3 style="margin:0;">Limite do MEI em {{ $year }}</h3><span class="helper">{{ $money($total) }} de {{ $money($limit) }}</span></div>
    <div style="height:10px;border-radius:99px;background:var(--border);overflow:hidden;margin:10px 0;" role="progressbar" aria-valuenow="{{ min(100, $percent) }}" aria-valuemin="0" aria-valuemax="100" aria-label="Quanto do limite já foi usado"><div style="height:100%;width:{{ min(100, $percent) }}%;background:{{ $percent >= 80 ? 'var(--danger-text)' : 'var(--primary)' }};"></div></div>
    <p style="margin:0;">{{ $percent > 100 ? 'Você passou do limite. Fale com um contador agora.' : ($percent >= 80 ? 'Você já usou '.number_format($percent, 1, ',', '.').'% do limite. Fale com um contador antes de passar.' : 'Você usou '.number_format($percent, 1, ',', '.').'% do limite.') }}</p>
</div>
<div class="card" style="margin-top:16px;"><div class="table-wrap"><table>
    <thead><tr><th>Mês</th><th class="num">Receita bruta</th><th class="num">Vendas</th><th class="num">Sem nota</th><th class="num">Com nota</th><th class="num">Devoluções do mês</th><th>Relatório do mês</th></tr></thead>
    <tbody>@foreach ($rows as $r)<tr>
        <td>{{ $r['label'] }}@if ($r['excess'])<div class="helper">devolveu {{ $money($r['excess']) }} a mais do que vendeu: veja com o contador</div>@endif</td>
        <td class="num"><strong>{{ $money($r['total']) }}</strong></td><td class="num">{{ $r['orders'] }}</td><td class="num">{{ $money($r['without']) }}</td><td class="num">{{ $money($r['with']) }}</td><td class="num">{{ $money($r['returns']) }}</td>
        <td>@if ($year < now()->year || $r['month'] <= now()->month)<a href="{{ route('commerce.reports', $keep + ['mes' => $r['month'], 'exportar' => 'pdf']) }}">Baixar PDF</a>@else — @endif</td></tr>@endforeach</tbody>
    <tfoot><tr><td><strong>Ano</strong></td><td class="num"><strong>{{ $money($total) }}</strong></td><td class="num">{{ $rows->sum('orders') }}</td><td class="num">{{ $money($rows->sum('without')) }}</td><td class="num">{{ $money($rows->sum('with')) }}</td><td class="num">{{ $money($rows->sum('returns')) }}</td><td></td></tr></tfoot>
</table></div></div>
<div class="card" style="margin-top:16px;">
    <strong>Antes de usar</strong>
    <ul style="margin:8px 0 0;padding-left:20px;line-height:1.7;">
        <li>Só entram as vendas registradas no Foxy. Vendeu por fora? Some à mão.</li>
        <li>"Sem nota" são os pedidos sem nota ligada. "Sem nota" e "Com nota" já vêm com as devoluções do mês descontadas.</li>
        <li>As regras de nota do MEI mudam em 1º de janeiro de 2027. Confirme com um contador como fica o seu caso.</li>
    </ul>
</div>
