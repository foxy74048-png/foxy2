<?php

namespace App\Commerce\Channels;

use App\Models\User;
use App\Platform\Organizations\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pergunta de comprador num anúncio do marketplace (aberta, respondida ou encerrada no canal).
 */
class ChannelQuestion extends Model
{
    use BelongsToOrganization, HasUlids;

    public const STATUSES = ['open' => 'Sem resposta', 'answered' => 'Respondidas', 'closed' => 'Encerradas'];

    protected $table = 'commerce_channel_questions';

    protected $fillable = ['connection_id', 'listing_id', 'external_id', 'external_item_id', 'text', 'status', 'asked_at', 'answer', 'answered_at', 'answered_by', 'error'];

    protected function casts(): array
    {
        return ['asked_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(ChannelConnection::class, 'connection_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }
}
