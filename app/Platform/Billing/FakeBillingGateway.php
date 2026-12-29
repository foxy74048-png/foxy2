<?php

namespace App\Platform\Billing;

/**
 * Stripe de mentira para os testes: guarda o que foi pedido e aceita webhooks com a assinatura "valida".
 */
class FakeBillingGateway implements BillingGateway
{
    public array $checkouts = [];

    public array $portals = [];

    public array $updates = [];

    /** @var array<string, array> */
    public array $subscriptions = [];

    public function checkoutUrl(array $params): string
    {
        $this->checkouts[] = $params;

        return 'https://checkout.stripe.test/c/'.count($this->checkouts);
    }

    public function portalUrl(string $customerId, string $returnUrl): string
    {
        $this->portals[] = ['customer' => $customerId, 'return_url' => $returnUrl];

        return 'https://billing.stripe.test/p/'.$customerId;
    }

    public function parseWebhook(string $payload, ?string $signature): array
    {
        if ($signature !== 'valida') {
            throw new InvalidWebhook('Assinatura inválida.');
        }

        return json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
    }

    public function subscription(string $id): array
    {
        return $this->subscriptions[$id] ?? throw new InvalidWebhook("Assinatura {$id} não existe no Stripe falso.");
    }

    public function updateItems(string $id, array $items): array
    {
        $this->updates[] = ['id' => $id, 'items' => $items];
        $data = collect($this->subscription($id)['items']['data'])->keyBy('id');
        foreach ($items as $n => $item) {
            $key = $item['id'] ?? 'si_novo'.$n;
            if (! empty($item['deleted'])) {
                $data->forget($key);
            } else {
                $old = $data->get($key, []);
                $data->put($key, ['id' => $key, 'price' => ['id' => $item['price'] ?? $old['price']['id']], 'quantity' => $item['quantity'] ?? 1] + $old);
            }
        }
        $this->subscriptions[$id]['items']['data'] = $data->values()->all();

        return $this->subscriptions[$id];
    }
}
