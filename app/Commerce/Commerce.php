<?php

namespace App\Commerce;

use App\Platform\Integrations\Integration;
use App\Platform\Organizations\Organization;

/**
 * O Foxy Commerce como sistema do Core: as lojas são organizações desta integração (docs/09, F2).
 */
class Commerce
{
    public const SLUG = 'commerce';

    /** Cidade de demonstração (commerce:cidade-demo): lojas fictícias, fora da lista de cidades e do Foxy Admin. */
    public const DEMO_CITY = 'pocos-de-caldas-exemplo-mg';

    /** Centro da cidade de exemplo (Poços de Caldas), para o raio funcionar de qualquer lugar. */
    public const DEMO_CENTER = [-21.788, -46.561];

    public const DEMO_REF = 'demo-cidade-';

    public static function isDemo(?Organization $organization): bool
    {
        return str_starts_with((string) $organization?->external_ref, self::DEMO_REF);
    }

    public static function integration(): Integration
    {
        return Integration::firstOrCreate(['slug' => self::SLUG], ['name' => 'Foxy Commerce']);
    }
}
