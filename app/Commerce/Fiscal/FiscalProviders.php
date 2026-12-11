<?php

namespace App\Commerce\Fiscal;

/**
 * Qual provedor usar. Nos testes: FiscalProviders::fake($provider).
 */
class FiscalProviders
{
    private static ?FiscalProvider $fake = null;

    public static function fake(?FiscalProvider $provider): void
    {
        self::$fake = $provider;
    }

    public static function for(FiscalSettings $settings): FiscalProvider
    {
        return self::$fake ?? match ($settings->provider) {
            'focusnfe' => app(FocusNfeProvider::class),
            default => throw new FiscalError('Provedor fiscal desconhecido.'),
        };
    }
}
