<?php

namespace App\Commerce\City;

use App\Commerce\Orders\Order;
use App\Platform\Organizations\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Avaliação da loja, só de quem comprou (uma por pedido concluído). A loja responde ou contesta; quem esconde é a
 * Foxy, pelo Admin, para a nota valer alguma coisa.
 */
class Review extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $table = 'commerce_reviews';

    protected $fillable = ['order_id', 'author', 'rating', 'comment', 'reply', 'replied_at', 'reported_at', 'report_reason', 'hidden_at'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'replied_at' => 'datetime', 'reported_at' => 'datetime', 'hidden_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    /** Só o primeiro nome aparece em público. */
    public static function publicName(?string $name): string
    {
        return Str::limit(Str::before(trim((string) $name), ' ') ?: 'Cliente', 40, '');
    }

    public function situation(): string
    {
        return $this->hidden_at ? 'Escondida pela Foxy' : ($this->reported_at ? 'Contestada, em análise' : 'Publicada');
    }

    /** @return Collection<string, array{average: string, count: int}> nota por organização (cruza lojas de propósito) */
    public static function scores(iterable $organizationIds): Collection
    {
        return static::withoutGlobalScopes()->whereNull('hidden_at')->whereIn('organization_id', $organizationIds)
            ->selectRaw('organization_id, avg(rating) as average, count(*) as total')->groupBy('organization_id')->get()
            ->mapWithKeys(fn ($r) => [$r->organization_id => ['average' => number_format((float) $r->average, 1, ',', ''), 'count' => (int) $r->total]]);
    }
}
