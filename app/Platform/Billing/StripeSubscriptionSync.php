<?php

namespace App\Platform\Billing;

/**
 * Copia para a nossa assinatura o que o Stripe diz agora. Usado pelo webhook e pela resposta de uma troca de plano:
 * a fonte é sempre o objeto do Stripe, nunca um parâmetro da tela.
 */
class StripeSubscriptionSync
{
    public static function apply(Subscription $subscription, array $stripe): void
    {
        $items = self::items($subscription->product, $stripe);
        $priceId = $items['plan']['price']['id'] ?? null;
        // Versões novas da API do Stripe trazem o fim do período no item; as antigas, na assinatura.
        $periodEnd = $items['plan']['current_period_end'] ?? $stripe['current_period_end'] ?? null;

        $subscription->fill([
            'status' => $stripe['status'],
            'plan' => self::planFor($subscription->product, $priceId) ?? $subscription->plan,
            'product_packs' => (int) ($items['pack']['quantity'] ?? 0),
            'current_period_end' => $periodEnd ? now()->setTimestamp($periodEnd) : null,
            'cancel_at_period_end' => (bool) ($stripe['cancel_at_period_end'] ?? false),
        ])->save();

        SubscriptionChanged::dispatch($subscription);
    }

    /** Separa o item do plano do item dos pacotes extras (a ordem no Stripe não é garantida). @return array{plan: ?array, pack: ?array} */
    public static function items(string $product, array $stripe): array
    {
        $packPrice = config("{$product}.product_pack.stripe_price");
        $found = ['plan' => null, 'pack' => null];
        foreach ($stripe['items']['data'] ?? [] as $item) {
            $found[$packPrice && ($item['price']['id'] ?? null) === $packPrice ? 'pack' : 'plan'] ??= $item;
        }

        return $found;
    }

    private static function planFor(string $product, ?string $priceId): ?string
    {
        foreach (config("{$product}.plans", []) as $key => $plan) {
            if ($priceId && ($plan['stripe_price'] ?? null) === $priceId) {
                return $key;
            }
        }

        return null;
    }
}
