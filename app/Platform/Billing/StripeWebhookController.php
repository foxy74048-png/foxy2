<?php

namespace App\Platform\Billing;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Webhook do Stripe (público, sem CSRF). Só confia no evento depois de conferir a assinatura; cada evento é
 * processado uma vez. A situação vem sempre do objeto de assinatura do Stripe, nunca de parâmetro da tela.
 */
class StripeWebhookController
{
    public function __invoke(Request $request, BillingGateway $gateway): Response
    {
        try {
            $event = $gateway->parseWebhook($request->getContent(), $request->header('Stripe-Signature'));
        } catch (InvalidWebhook) {
            return response('Assinatura inválida.', 400);
        }

        $object = $event['data']['object'] ?? [];

        if (DB::table('stripe_events')->where('id', $event['id'])->exists()) {
            return response('Já processado.', 200);
        }

        try {
            DB::transaction(function () use ($event, $object, $gateway) {
                DB::table('stripe_events')->insert(['id' => $event['id'], 'type' => $event['type'], 'processed_at' => now()]);

                match ($event['type']) {
                    'checkout.session.completed' => $this->checkoutCompleted($object, $gateway),
                    'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted' => $this->subscriptionUpdated($object),
                    default => null,
                };
            });
        } catch (QueryException $e) {
            // Evento repetido: já foi processado.
            if (DB::table('stripe_events')->where('id', $event['id'])->exists()) {
                return response('Já processado.', 200);
            }

            throw $e;
        }

        return response('ok', 200);
    }

    private function checkoutCompleted(array $session, BillingGateway $gateway): void
    {
        // A conta do Stripe é da Foxy toda: pagamentos do Foxy Studio também chegam aqui e não são deste app.
        if (($session['mode'] ?? null) !== 'subscription' || empty($session['subscription']) || empty($session['client_reference_id'])) {
            return;
        }

        $subscription = Subscription::find($session['client_reference_id'] ?? null);
        if (! $subscription) {
            Log::warning('Stripe: checkout sem assinatura conhecida.', ['session' => $session['id'] ?? null]);

            return;
        }

        $subscription->fill([
            'stripe_customer_id' => $session['customer'] ?? $subscription->stripe_customer_id,
            'stripe_subscription_id' => $session['subscription'],
        ]);
        StripeSubscriptionSync::apply($subscription, $gateway->subscription($session['subscription']));
    }

    private function subscriptionUpdated(array $stripe): void
    {
        $subscription = Subscription::where('stripe_subscription_id', $stripe['id'] ?? '')->first()
            ?? Subscription::find($stripe['metadata']['subscription_ref'] ?? null);

        if (! $subscription) {
            // Chega antes do checkout.session.completed: o checkout liga os dois depois.
            return;
        }

        $subscription->fill(['stripe_subscription_id' => $stripe['id'], 'stripe_customer_id' => $stripe['customer'] ?? $subscription->stripe_customer_id]);
        StripeSubscriptionSync::apply($subscription, $stripe);
    }
}
