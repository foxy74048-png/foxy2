<?php

namespace App\Commerce\Returns;

use App\Commerce\Finance\Payable;
use App\Commerce\Orders\Order;
use App\Platform\Organizations\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Devolução de um pedido. Só ReturnService cria e muda (estoque, financeiro e pedido andam juntos). */
class OrderReturn extends Model
{
    use BelongsToOrganization, HasUlids;

    public const STATUSES = ['requested' => 'Aguardando a loja', 'done' => 'Concluída', 'refused' => 'Encerrada sem devolução', 'undone' => 'Desfeita'];

    public const KINDS = ['arrependimento' => 'Desistência da compra', 'defeito' => 'Defeito ou produto errado', 'outro' => 'Outro motivo'];

    protected $table = 'commerce_order_returns';

    protected $fillable = ['order_id', 'status', 'origin', 'kind', 'reason', 'pix_key', 'items', 'goods_cents', 'shipping_cents', 'refund_cents',
        'receivable_cents', 'payable_id', 'answer', 'done_at', 'created_by'];

    protected $hidden = ['pix_key'];

    protected function casts(): array
    {
        return ['items' => 'array', 'pix_key' => 'encrypted', 'done_at' => 'datetime', 'goods_cents' => 'integer', 'shipping_cents' => 'integer', 'refund_cents' => 'integer', 'receivable_cents' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payable(): BelongsTo
    {
        return $this->belongsTo(Payable::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /** Número para o comprador citar na conversa. */
    public function protocol(): string
    {
        return strtoupper(substr($this->id, -8));
    }

    /** O que falta (ou não) com o dinheiro. */
    public function moneyLabel(): string
    {
        return match (true) {
            $this->status !== 'done' || $this->refund_cents === 0 => '—',
            $this->payable?->status === 'aberto' => 'Falta devolver o dinheiro',
            $this->payable?->status === 'pago' => 'Dinheiro devolvido em '.$this->payable->paid_at->format('d/m/Y'),
            $this->payable !== null => 'Conta cancelada no Financeiro',
            $this->receivable_cents > 0 => 'Abatido das parcelas',
            default => 'Acertado pelo marketplace',
        };
    }
}
