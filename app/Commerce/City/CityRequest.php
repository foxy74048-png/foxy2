<?php

namespace App\Commerce\City;

use App\Commerce\Stores\Store;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * "Não achou? Peça às lojas": o morador diz o que procura e as lojas aprovadas da cidade respondem pelo WhatsApp.
 * Sem organização (é da cidade). Vale 7 dias e é apagado 30 dias depois; a pessoa encerra pelo link assinado.
 */
class CityRequest extends Model
{
    use HasUlids;

    public const DAYS = 7;

    public const KEEP_DAYS = 30;

    /** Pedidos abertos ao mesmo tempo por número de WhatsApp. */
    public const MAX_OPEN = 5;

    protected $table = 'commerce_city_requests';

    protected $fillable = ['city_slug', 'item', 'segment', 'neighborhood', 'name', 'whatsapp', 'answered_by', 'accepted_terms_at', 'expires_at'];

    protected function casts(): array
    {
        return ['answered_by' => 'array', 'accepted_terms_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function scopeOpen(Builder $query, string $city): void
    {
        $query->where('city_slug', $city)->where('expires_at', '>', now())->latest()->orderByDesc('id');
    }

    /** Lojas veem só o primeiro nome na lista. */
    public function firstName(): string
    {
        return Review::publicName($this->name);
    }

    public function segmentLabel(): string
    {
        return $this->segment ? config('commerce.segments.'.$this->segment, 'Outros') : 'Qualquer segmento';
    }

    public function answeredBy(Store $store): bool
    {
        return in_array($store->organization_id, $this->answered_by ?? [], true);
    }

    /** Anota que a loja chamou a pessoa e devolve o link da conversa. */
    public function answer(Store $store): string
    {
        DB::transaction(function () use ($store) {
            $fresh = static::lockForUpdate()->findOrFail($this->id);
            $fresh->update(['answered_by' => array_values(array_unique([...($fresh->answered_by ?? []), $store->organization_id]))]);
        });
        $text = "Olá, {$this->firstName()}! Sou da loja {$store->name}. Vi no Commerce da Cidade que você procura: {$this->item}.\n".route('commerce.storefront.home', [$store->slug, 'via' => 'cidade']);

        return 'https://wa.me/'.(strlen($this->whatsapp) <= 11 ? '55' : '').$this->whatsapp.'?text='.rawurlencode($text);
    }

    public function manageUrl(): string
    {
        return URL::signedRoute('commerce.city.request.manage', ['cityRequest' => $this->id]);
    }

    public static function prune(): int
    {
        return static::where('expires_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }
}
