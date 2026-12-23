<?php

namespace App\Commerce\Stores;

use App\Commerce\Commerce;
use App\Platform\Files\File;
use App\Platform\Organizations\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A loja (1:1 com a organização). A loja própria pública acha a loja pelo slug, sem usuário logado:
 * nesse caso tirar o escopo explicitamente e montar o contexto da loja achada (docs/09, seção 7).
 */
class Store extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $table = 'commerce_stores';

    protected $fillable = [
        'organization_id', 'slug', 'name', 'whatsapp', 'published_at', 'pix_key', 'pix_name', 'pix_city', 'payment_instructions',
        'delivery', 'primary_color', 'logo_file_id', 'about', 'whatsapp_settings', 'mode', 'hide_sold_out',
        'city_status', 'city_note', 'city_slug', 'city_name', 'city_state', 'neighborhood', 'segment', 'online_only', 'same_day',
        'legal_name', 'legal_document', 'legal_address', 'opening_hours', 'latitude', 'longitude', 'simple_menu',
    ];

    /** Distância até o morador nesta consulta (CityCatalog); null = sem lugar escolhido. */
    public ?float $distanceKm = null;

    public const DAYS = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 7 => 'dom'];

    public const CITY_STATUSES = ['pending' => 'aguardando aprovação', 'approved' => 'no catálogo', 'refused' => 'não aprovada'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'delivery' => 'array', 'whatsapp_settings' => 'array', 'hide_sold_out' => 'boolean', 'online_only' => 'boolean', 'same_day' => 'array', 'opening_hours' => 'array', 'latitude' => 'float', 'longitude' => 'float', 'simple_menu' => 'boolean'];
    }

    public function logo(): BelongsTo
    {
        return $this->belongsTo(File::class, 'logo_file_id');
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /** Modo catálogo: sem carrinho nem Pix; a cliente pede pelo WhatsApp da loja. */
    public function isCatalog(): bool
    {
        return $this->mode === 'catalogo';
    }

    /** Aprovada no Commerce da Cidade (só aparece se também estiver publicada e em dia). */
    public function inCity(): bool
    {
        return $this->city_status === 'approved';
    }

    /** Loja fictícia da cidade de demonstração. */
    public function isDemo(): bool
    {
        return Commerce::isDemo($this->organization);
    }

    /** "a 1,2 km". Quem vende de casa não mostra a distância: daria para descobrir onde a pessoa mora. */
    public function distanceLabel(): ?string
    {
        return match (true) {
            $this->distanceKm === null => null,
            (bool) $this->online_only => 'perto de você',
            $this->distanceKm < 1 => 'a menos de 1 km',
            default => 'a '.number_format($this->distanceKm, 1, ',', '').' km',
        };
    }

    public function cityLabel(): string
    {
        return $this->city_name.' - '.$this->city_state;
    }

    public function segmentLabel(): string
    {
        return config('commerce.segments.'.$this->segment, 'Loja');
    }

    /** Aberta neste momento? null = a loja não informou o horário. */
    public function isOpenNow(): ?bool
    {
        if (empty($this->opening_hours)) {
            return null;
        }
        $now = now('America/Sao_Paulo');
        $today = $this->opening_hours[$now->isoWeekday()] ?? null;

        return $today !== null && $now->format('H:i') >= $today['open'] && $now->format('H:i') < $today['close'];
    }

    /** "seg 09:00 às 18:00 · ter ..." */
    public function hoursLabel(): string
    {
        return collect($this->opening_hours ?? [])->map(fn (array $h, int $day) => self::DAYS[$day].' '.$h['open'].' às '.$h['close'])->implode(' · ');
    }

    /** Quem vende, como a lei do comércio eletrônico pede (nome, CPF/CNPJ e endereço). */
    public function isIdentified(): bool
    {
        return filled($this->legal_name) && filled($this->legal_document) && filled($this->legal_address);
    }

    /** Ainda dá tempo de pedir e receber hoje? Loja com carrinho precisa ter a entrega local ligada. */
    public function deliversToday(): bool
    {
        $now = now('America/Sao_Paulo');

        return ! empty($this->same_day['until'])
            && ($this->isCatalog() || ! empty($this->delivery['local']))
            && in_array($now->isoWeekday(), $this->same_day['days'] ?? [], true)
            && $now->format('H:i') < $this->same_day['until'];
    }

    /** O que falta para publicar (vazio = pode publicar). */
    public function publishProblem(): ?string
    {
        if ($this->isCatalog()) {
            return preg_replace('/\D/', '', (string) $this->whatsapp) === '' ? 'Para publicar o catálogo, preencha o WhatsApp da loja: é para ele que as clientes mandam o pedido.' : null;
        }

        return ! $this->pixReady() || $this->deliveryOptions() === []
            ? 'Para publicar a loja com carrinho, preencha o Pix (chave, nome e cidade do recebedor) e ligue pelo menos uma forma de entrega. Ou escolha "Só catálogo": aí basta o WhatsApp.'
            : null;
    }

    public function pixReady(): bool
    {
        return filled($this->pix_key) && filled($this->pix_name) && filled($this->pix_city);
    }

    /**
     * Formas de entrega ligadas. Com taxa por bairro, cada bairro é uma opção (chave "local-centro").
     *
     * @return array<string, array{label: string, fee_cents: int, min_cents: int, detail: ?string, zone: ?string}>
     */
    public function deliveryOptions(): array
    {
        $d = $this->delivery ?? [];
        $options = [];
        if (! empty($d['pickup'])) {
            $options['pickup'] = ['label' => 'Retirar na loja', 'fee_cents' => 0, 'detail' => $d['pickup_address'] ?? null];
        }
        if (! empty($d['local'])) {
            $local = ['label' => 'Entrega local', 'fee_cents' => (int) ($d['local_fee_cents'] ?? 0), 'min_cents' => (int) ($d['local_min_cents'] ?? 0), 'detail' => $d['local_area'] ?? null];
            if (empty($d['local_zones'])) {
                $options['local'] = $local;
            }
            foreach ($d['local_zones'] ?? [] as $zone) {
                $options['local-'.Str::slug($zone['name'])] = ['label' => 'Entrega: '.$zone['name'], 'fee_cents' => (int) $zone['fee_cents'], 'zone' => $zone['name'], 'detail' => null] + $local;
            }
        }
        if (! empty($d['shipping'])) {
            $options['shipping'] = ['label' => 'Envio pelos Correios/transportadora', 'fee_cents' => (int) ($d['shipping_fee_cents'] ?? 0), 'detail' => $d['shipping_note'] ?? null];
        }

        return array_map(fn (array $o) => $o + ['min_cents' => 0, 'zone' => null], $options);
    }

    public function color(): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', (string) $this->primary_color) ? $this->primary_color : '#5b3fd1';
    }

    public function whatsappLink(string $text): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->whatsapp);
        if ($digits === '') {
            return null;
        }

        return 'https://wa.me/'.(strlen($digits) <= 11 ? '55'.$digits : $digits).'?text='.rawurlencode($text);
    }

    /**
     * Endereço livre a partir do nome: sem acento, sem palavra reservada, com -2, -3... se já existir.
     */
    public static function availableSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 50, '') ?: 'loja';

        if (in_array($base, config('commerce.reserved_slugs'), true)) {
            $base .= '-loja';
        }

        $slug = $base;
        for ($i = 2; static::withoutGlobalScopes()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
