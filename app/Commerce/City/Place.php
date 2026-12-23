<?php

namespace App\Commerce\City;

use App\Commerce\Stores\Store;
use Illuminate\Http\Request;

/**
 * Onde o morador está, só se ele tocar em "Perto de mim". Fica na sessão, arredondado (cerca de 100 m), e some com
 * ela: não vai para o banco de pedidos, para as lojas nem para o endereço da página.
 */
class Place
{
    public const RADIUS = [2, 5, 10, 20, 50];

    private const KEY = 'commerce_place';

    public function __construct(public readonly float $latitude, public readonly float $longitude, public readonly int $km) {}

    public static function current(Request $request): ?self
    {
        $p = $request->session()->get(self::KEY);

        return $p ? new self($p['lat'], $p['lng'], $p['km']) : null;
    }

    public static function remember(Request $request, float $latitude, float $longitude, int $km): self
    {
        $request->session()->put(self::KEY, ['lat' => round($latitude, 3), 'lng' => round($longitude, 3), 'km' => $km]);

        return self::current($request);
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }

    /** Distância em linha reta (fórmula de haversine). */
    public function distanceTo(Store $store): float
    {
        $lat = deg2rad((float) $store->latitude - $this->latitude);
        $lng = deg2rad((float) $store->longitude - $this->longitude);
        $a = sin($lat / 2) ** 2 + cos(deg2rad($this->latitude)) * cos(deg2rad((float) $store->latitude)) * sin($lng / 2) ** 2;

        return 12742 * asin(min(1, sqrt($a)));
    }

    /** Quadrado que contém o raio, para o banco descartar logo o que está longe. @return array{0: float[], 1: float[]} */
    public function box(): array
    {
        $lat = $this->km / 111;
        $lng = $this->km / (111 * max(0.1, cos(deg2rad($this->latitude))));

        return [[$this->latitude - $lat, $this->latitude + $lat], [$this->longitude - $lng, $this->longitude + $lng]];
    }

    /** "-21.7878, -46.5613" ou um link comprido do Google Maps → coordenadas no Brasil (null = não entendi). @return array{0: float, 1: float}|null */
    public static function parse(string $text): ?array
    {
        if (! preg_match('/(-?\d{1,2}\.\d{2,})\s*,\s*(-?\d{1,3}\.\d{2,})/', $text, $m)) {
            return null;
        }
        [$lat, $lng] = [(float) $m[1], (float) $m[2]];

        return $lat >= -34 && $lat <= 6 && $lng >= -74 && $lng <= -28 ? [$lat, $lng] : null;
    }
}
