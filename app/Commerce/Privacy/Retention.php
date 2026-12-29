<?php

namespace App\Commerce\Privacy;

use App\Commerce\City\CityRequest;
use App\Commerce\City\Courier;
use App\Commerce\Returns\OrderReturn;

/** Limpeza diária do que já cumpriu a finalidade (LGPD, art. 16). Prazos também descritos em /cidade/privacidade. */
class Retention
{
    /** Cadastro de entregador recusado e não corrigido. */
    public const REFUSED_COURIER_DAYS = 90;

    /** Chave Pix do comprador depois da devolução concluída, se não houver dinheiro para devolver. */
    public const PIX_DAYS = 30;

    /** @return array{requests: int, couriers: int, pix: int} */
    public static function run(): array
    {
        return [
            'requests' => CityRequest::prune(),
            'couriers' => Courier::where('status', 'refused')->where('updated_at', '<', now()->subDays(self::REFUSED_COURIER_DAYS))->delete(),
            // Todas as lojas de propósito: a tarefa roda sem usuário e só apaga a chave.
            'pix' => OrderReturn::withoutGlobalScopes()->whereNotNull('pix_key')->whereIn('status', ['done', 'undone'])->where('done_at', '<', now()->subDays(self::PIX_DAYS))
                ->where(fn ($q) => $q->whereNull('payable_id')->orWhereHas('payable', fn ($p) => $p->withoutGlobalScopes()->where('status', '!=', 'aberto')))
                ->update(['pix_key' => null]),
        ];
    }
}
