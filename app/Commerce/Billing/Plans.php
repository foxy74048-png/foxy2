<?php

namespace App\Commerce\Billing;

use App\Commerce\Commerce;
use App\Platform\Billing\Subscription;
use App\Platform\Organizations\Organization;

/**
 * Planos e limites do Commerce (config/commerce.php). Única regra de limite do produto: não repetir em tela.
 */
class Plans
{
    public static function all(): array
    {
        return config('commerce.plans');
    }

    public static function subscription(Organization $organization): ?Subscription
    {
        return Subscription::for($organization, Commerce::SLUG);
    }

    /**
     * Limite em vigor (null = sem limite). Fundador e teste usam os limites do teste; pagante, os do plano.
     */
    public static function limit(Organization $organization, string $key): ?int
    {
        $subscription = self::subscription($organization);
        $plan = $subscription?->isPaying() ? config("commerce.plans.{$subscription->plan}") : null;
        $limits = $plan['limits'] ?? config('commerce.trial_limits');

        $limit = $limits[$key] ?? null;

        return $limit !== null && $key === 'products' && $plan ? $limit + $subscription->product_packs * config('commerce.product_pack.products') : $limit;
    }

    /** Limite de um plano com pacotes, antes de contratar (null = sem limite). */
    public static function productsWith(string $plan, int $packs): ?int
    {
        $limit = config("commerce.plans.{$plan}.limits.products");

        return $limit === null ? null : $limit + $packs * config('commerce.product_pack.products');
    }

    public static function monthlyCents(string $plan, int $packs): int
    {
        return (int) config("commerce.plans.{$plan}.price_cents", 0) + $packs * (int) config('commerce.product_pack.price_cents');
    }

    /** Ex.: "+150 produtos por R$ 9,99/mês". */
    public static function packLabel(): string
    {
        return '+'.config('commerce.product_pack.products').' produtos por '.self::money((int) config('commerce.product_pack.price_cents')).'/mês';
    }

    /** Fim das mensagens de limite de produtos. */
    public static function moreProducts(): string
    {
        return 'aumente o limite em Assinatura ('.self::packLabel().')';
    }

    public static function money(int $cents): string
    {
        return 'R$ '.number_format($cents / 100, 2, ',', '.');
    }

    public static function name(?string $plan): ?string
    {
        return $plan ? config("commerce.plans.{$plan}.name", $plan) : null;
    }

    public static function priceLabel(string $plan): string
    {
        return self::money((int) config("commerce.plans.{$plan}.price_cents")).'/mês';
    }
}
