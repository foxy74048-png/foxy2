<?php

namespace App\Commerce\Channels;

use App\Platform\Organizations\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Anúncio trazido do canal que ainda não está ligado a produto do Foxy (pendente, ligado ou ignorado).
 */
class ListingImport extends Model
{
    use BelongsToOrganization, HasUlids;

    public const STATES = ['pending' => 'Para ligar', 'linked' => 'Ligado', 'ignored' => 'Ignorado'];

    protected $table = 'commerce_listing_imports';

    protected $fillable = ['connection_id', 'external_id', 'title', 'price_cents', 'channel_status', 'fulfillment', 'permalink', 'category', 'variations', 'state'];

    protected function casts(): array
    {
        return ['variations' => 'array', 'price_cents' => 'integer'];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(ChannelConnection::class, 'connection_id');
    }

    public function toExternal(): ExternalListing
    {
        return new ExternalListing($this->external_id, $this->title, $this->price_cents, $this->channel_status, $this->variations,
            $this->permalink, $this->fulfillment, $this->category);
    }
}
