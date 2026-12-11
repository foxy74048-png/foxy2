<?php

namespace App\Commerce\Fiscal;

use App\Commerce\Orders\Order;
use App\Platform\Files\File;
use App\Platform\Organizations\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nota fiscal de um pedido. source: manual (XML ou chave digitada), o canal que trouxe, ou "foxy" (emitida pelo
 * Foxy no provedor fiscal; status processando → autorizada/recusada, e cancelada).
 */
class FiscalDocument extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $table = 'commerce_fiscal_documents';

    public const STATUSES = ['processing' => 'Processando', 'authorized' => 'Autorizada', 'error' => 'Recusada', 'canceled' => 'Cancelada'];

    protected $fillable = ['order_id', 'source', 'access_key', 'number', 'series', 'issued_at', 'total_cents', 'xml_file_id',
        'status', 'provider_ref', 'danfe_url', 'error', 'sent_to_channel_at', 'channel_error'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'total_cents' => 'integer', 'sent_to_channel_at' => 'datetime'];
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Conta como "o pedido tem nota": autorizada ou ainda processando (não emitir duas). */
    public function isActive(): bool
    {
        return in_array($this->status, ['authorized', 'processing'], true);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function xml(): BelongsTo
    {
        return $this->belongsTo(File::class, 'xml_file_id');
    }

    /** Chave em blocos de 4, como no DANFE. */
    public function formattedKey(): ?string
    {
        return $this->access_key ? trim(chunk_split($this->access_key, 4, ' ')) : null;
    }
}
