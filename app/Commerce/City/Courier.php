<?php

namespace App\Commerce\City;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

/**
 * Entregador, agência de motos ou frete da cidade. Não é de nenhuma loja (por isso sem organização) e não tem login:
 * edita por link assinado. A Foxy aprova e apresenta; preço, pagamento e entrega são combinados direto com quem chama.
 */
class Courier extends Model
{
    use HasUlids;

    public const KINDS = ['autonomo' => 'Autônomo', 'empresa' => 'Agência ou empresa'];

    public const VEHICLES = [
        'bicicleta' => 'Bicicleta', 'moto' => 'Moto', 'carro' => 'Carro', 'utilitario' => 'Utilitário ou picape', 'van' => 'Van', 'caminhao' => 'Caminhão',
    ];

    public const STATUSES = ['pending' => 'Aguardando aprovação', 'approved' => 'Aprovado', 'refused' => 'Não aprovado'];

    protected $table = 'commerce_couriers';

    protected $attributes = ['status' => 'pending'];

    protected $fillable = [
        'city_slug', 'kind', 'name', 'document', 'whatsapp', 'vehicles', 'areas', 'price_note', 'hours_note', 'public', 'paused', 'status', 'note', 'accepted_terms_at',
    ];

    protected function casts(): array
    {
        return ['vehicles' => 'array', 'public' => 'boolean', 'paused' => 'boolean', 'accepted_terms_at' => 'datetime'];
    }

    public function scopeAvailable(Builder $query, string $city, ?string $vehicle = null): void
    {
        $query->where('city_slug', $city)->where('status', 'approved')->where('paused', false)
            ->when($vehicle, fn ($q) => $q->whereJsonContains('vehicles', $vehicle))->orderBy('name');
    }

    public function vehiclesLabel(): string
    {
        return implode(', ', array_intersect_key(self::VEHICLES, array_flip($this->vehicles ?? [])));
    }

    public function whatsappLink(string $text): string
    {
        return 'https://wa.me/'.(strlen($this->whatsapp) <= 11 ? '55' : '').$this->whatsapp.'?text='.rawurlencode($text);
    }

    public function editUrl(): string
    {
        return URL::signedRoute('commerce.city.courier.edit', ['courier' => $this->id]);
    }

    /** Pedido de orçamento. O endereço completo só vai depois, na conversa, por quem chama. */
    public static function quoteText(string $who, ?string $what, ?string $from, ?string $to): string
    {
        return implode("\n", array_filter([
            "Olá! {$who} Vi seu contato no Commerce da Cidade e preciso de um orçamento.",
            $what ? 'O que levar: '.$what : null, $from ? 'Retirada: '.$from : null, $to ? 'Entrega: '.$to : null,
        ]));
    }
}
