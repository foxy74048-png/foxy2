<?php

namespace App\Commerce\Insights;

use App\Commerce\Orders\Order;
use App\Commerce\Returns\OrderReturn;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Receita bruta do MEI, mês a mês, nas linhas do Relatório Mensal das Receitas Brutas (formulário do Portal do
 * Empreendedor). Venda = total cobrado do cliente (com entrega, sem tirar taxa de canal), na data do pedido. A
 * devolução sai no mês em que aconteceu. Só enxerga o que foi registrado no Foxy.
 */
class MeiReport
{
    public const ACTIVITIES = ['comercio' => 'Revendo produtos (comércio)', 'industria' => 'Vendo o que eu fabrico (indústria)'];

    private const MONTHS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    /** @return Collection<int, array{month: int, label: string, orders: int, without: int, with: int, returns: int, total: int, excess: int}> */
    public function year(int $year): Collection
    {
        $range = [Carbon::create($year)->startOfYear(), Carbon::create($year)->endOfYear()];
        $orders = Order::sold()->whereBetween('placed_at', $range)->withCount(['invoices as authorized' => fn ($q) => $q->where('status', 'authorized')])
            ->get(['id', 'placed_at', 'total_cents'])->groupBy(fn (Order $o) => $o->placed_at->month);
        // Pedido cancelado já não conta como venda: a devolução dele não pode descontar de novo.
        $returns = OrderReturn::where('status', 'done')->whereBetween('done_at', $range)->whereHas('order', fn ($q) => $q->sold())
            ->with(['order' => fn ($q) => $q->withCount(['invoices as authorized' => fn ($q) => $q->where('status', 'authorized')])])
            ->get()->groupBy(fn (OrderReturn $r) => $r->done_at->month);

        return collect(range(1, 12))->map(function (int $month) use ($orders, $returns) {
            [$with, $without] = $orders->get($month, collect())->partition(fn (Order $o) => $o->authorized > 0);
            [$backWith, $backWithout] = $returns->get($month, collect())->partition(fn (OrderReturn $r) => $r->order->authorized > 0);
            $lines = [(int) $without->sum('total_cents') - (int) $backWithout->sum('refund_cents'), (int) $with->sum('total_cents') - (int) $backWith->sum('refund_cents')];

            return [
                'month' => $month, 'label' => self::MONTHS[$month - 1], 'orders' => $with->count() + $without->count(),
                'without' => max(0, $lines[0]), 'with' => max(0, $lines[1]), 'returns' => (int) $backWith->sum('refund_cents') + (int) $backWithout->sum('refund_cents'),
                'total' => max(0, $lines[0]) + max(0, $lines[1]),
                'excess' => max(0, -$lines[0]) + max(0, -$lines[1]), // devolveu mais do que vendeu no mês
            ];
        });
    }

    /** Limite do ano; aberto no próprio ano, proporcional aos meses (fração conta como mês inteiro). */
    public static function limit(int $year, ?int $startMonth = null): int
    {
        $limits = config('commerce.mei_limits');
        $limit = $limits[$year] ?? $limits[$year < min(array_keys($limits)) ? min(array_keys($limits)) : max(array_keys($limits))];

        return $startMonth ? $limit['month'] * (13 - $startMonth) : $limit['year'];
    }

    /** As linhas I a X do formulário. @return array<int, array{0: string, 1: int}> */
    public static function form(array $month, string $activity): array
    {
        $zero = ['without' => 0, 'with' => 0, 'total' => 0];
        $c = $activity === 'comercio' ? $month : $zero;
        $i = $activity === 'industria' ? $month : $zero;

        return [
            ['I – Revenda de mercadorias com dispensa de emissão de documento fiscal', $c['without']],
            ['II – Revenda de mercadorias com documento fiscal emitido', $c['with']],
            ['III – Total das receitas com revenda de mercadorias (I + II)', $c['total']],
            ['IV – Venda de produtos industrializados com dispensa de emissão de documento fiscal', $i['without']],
            ['V – Venda de produtos industrializados com documento fiscal emitido', $i['with']],
            ['VI – Total das receitas com venda de produtos industrializados (IV + V)', $i['total']],
            ['VII – Receita com prestação de serviços com dispensa de emissão de documento fiscal', 0],
            ['VIII – Receita com prestação de serviços com documento fiscal emitido', 0],
            ['IX – Total das receitas com prestação de serviços (VII + VIII)', 0],
            ['X – Total geral das receitas brutas no mês (III + VI + IX)', $month['total']],
        ];
    }
}
