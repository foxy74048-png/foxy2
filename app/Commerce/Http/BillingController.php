<?php

namespace App\Commerce\Http;

use App\Commerce\Billing\Plans;
use App\Commerce\Catalog\Product;
use App\Commerce\Channels\ChannelConnection;
use App\Platform\Audit\Audit;
use App\Platform\Billing\BillingFailed;
use App\Platform\Billing\BillingGateway;
use App\Platform\Billing\StripeSubscriptionSync;
use App\Platform\Context\ExecutionContext;
use App\Platform\Memberships\Membership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Assinatura do Commerce pelo Stripe (docs/09, F3): Checkout para assinar, portal para cartão, faturas e
 * cancelamento. A situação só muda quando o webhook do Stripe confirma.
 */
class BillingController
{
    public function show(): View
    {
        return view('commerce.billing', [
            'subscription' => Plans::subscription(ExecutionContext::current()->organization),
            'plans' => Plans::all(),
            'pack' => config('commerce.product_pack'),
            'products' => Product::where('status', '!=', 'archived')->count(),
            'productLimit' => Plans::limit(ExecutionContext::current()->organization, 'products'),
        ]);
    }

    public function checkout(Request $request, BillingGateway $gateway): Response
    {
        [$plan, $packs] = $this->choice($request);
        $subscription = Plans::subscription(ExecutionContext::current()->organization);
        abort_unless($subscription, 404);
        $price = config("commerce.plans.{$plan}.stripe_price");

        if ($subscription->isPaying()) {
            return redirect()->route('commerce.billing')->withErrors(['billing' => 'A loja já tem assinatura. Mude o plano nesta página; cartão e faturas ficam em "Gerenciar assinatura".']);
        }
        if (! $price || ($packs > 0 && ! config('commerce.product_pack.stripe_price'))) {
            return redirect()->route('commerce.billing')->withErrors(['billing' => 'Este plano ainda não está disponível para assinatura. Fale com a Foxy.']);
        }

        $params = [
            'mode' => 'subscription',
            'line_items' => [['price' => $price, 'quantity' => 1], ...($packs > 0 ? [['price' => config('commerce.product_pack.stripe_price'), 'quantity' => $packs]] : [])],
            'client_reference_id' => $subscription->id,
            'subscription_data' => ['metadata' => ['subscription_ref' => $subscription->id, 'product' => $subscription->product]],
            'success_url' => route('commerce.billing.thanks'),
            'cancel_url' => route('commerce.billing'),
            'locale' => 'pt-BR',
            'allow_promotion_codes' => true,
        ];
        $subscription->stripe_customer_id
            ? $params['customer'] = $subscription->stripe_customer_id
            : $params['customer_email'] = $request->user()->email;

        // Quem assina durante o teste só paga quando o teste acabar (o Stripe exige pelo menos 2 dias de antecedência).
        if ($subscription->trial_ends_at?->gt(now()->addDays(2))) {
            $params['subscription_data']['trial_end'] = $subscription->trial_ends_at->getTimestamp();
        }

        Audit::record('commerce.billing.checkout_started', subject: $subscription, metadata: ['plan' => $plan, 'packs' => $packs]);

        return redirect()->away($gateway->checkoutUrl($params));
    }

    /**
     * Troca de plano e de pacotes de quem já assina. É feita aqui porque o portal do Stripe não altera assinatura com
     * mais de um item. O pedido leva a quantidade final, então clicar duas vezes não soma dois pacotes.
     */
    public function change(Request $request, BillingGateway $gateway): RedirectResponse
    {
        [$plan, $packs] = $this->choice($request);
        $organization = ExecutionContext::current()->organization;
        $subscription = Plans::subscription($organization);
        abort_unless($subscription?->isPaying(), 404);
        $fail = fn (string $message) => redirect()->route('commerce.billing')->withErrors(['billing' => $message])->withInput();

        if ($subscription->isPastDue()) {
            return $fail('Há um pagamento atrasado. Atualize o cartão em "Gerenciar assinatura" e depois mude o plano.');
        }
        if ($plan === $subscription->plan && $packs === $subscription->product_packs) {
            return redirect()->route('commerce.billing')->with('status', 'Nada mudou: este já é o seu plano.');
        }
        $price = config("commerce.plans.{$plan}.stripe_price");
        $packPrice = config('commerce.product_pack.stripe_price');
        if (! $price || ($packs > 0 && ! $packPrice)) {
            return $fail('Esta opção ainda não está disponível para assinatura. Fale com a Foxy.');
        }
        if ($problem = $this->overLimit($plan, $packs)) {
            return $fail($problem);
        }

        try {
            $current = StripeSubscriptionSync::items($subscription->product, $gateway->subscription($subscription->stripe_subscription_id));
            $items = [array_filter(['id' => $current['plan']['id'] ?? null, 'price' => $price, 'quantity' => 1])];
            if ($packs > 0) {
                $items[] = array_filter(['id' => $current['pack']['id'] ?? null, 'price' => $packPrice, 'quantity' => $packs]);
            } elseif ($current['pack']) {
                $items[] = ['id' => $current['pack']['id'], 'deleted' => true];
            }
            $updated = $gateway->updateItems($subscription->stripe_subscription_id, $items);
        } catch (BillingFailed $e) {
            report($e);

            return $fail('O Stripe não confirmou a mudança e nada foi alterado. Tente de novo em instantes.');
        }
        StripeSubscriptionSync::apply($subscription, $updated);
        Audit::record('commerce.billing.changed', subject: $subscription, metadata: ['plan' => $plan, 'packs' => $packs]);

        return redirect()->route('commerce.billing')->with('status', 'Pronto! Agora a assinatura é de '.Plans::money(Plans::monthlyCents($plan, $packs)).' por mês. A diferença dos dias deste mês entra na próxima fatura.');
    }

    /** @return array{string, int} plano e pacotes escolhidos (plano sem limite de produtos não leva pacote) */
    private function choice(Request $request): array
    {
        $data = $request->validate([
            'plan' => ['required', Rule::in(array_keys(Plans::all()))],
            'packs' => ['nullable', 'integer', 'min:0', 'max:'.config('commerce.product_pack.max')],
        ], [], ['plan' => 'plano', 'packs' => 'pacotes de produtos']);

        return [$data['plan'], Plans::productsWith($data['plan'], 0) === null ? 0 : (int) ($data['packs'] ?? 0)];
    }

    /** Diminuir só quando o que a loja usa hoje cabe: nada é apagado nem escondido sozinho. */
    private function overLimit(string $plan, int $packs): ?string
    {
        $limits = ['products' => Plans::productsWith($plan, $packs)] + config("commerce.plans.{$plan}.limits");
        $used = [
            'products' => [Product::where('status', '!=', 'archived')->count(), 'produtos ativos. Arquive alguns ou inclua mais pacotes'],
            'users' => [Membership::onTeam()->where('organization_id', ExecutionContext::current()->organization->getKey())->count(), 'pessoas na equipe. Remova alguém antes'],
            'channels' => [ChannelConnection::where('status', '!=', 'disconnected')->count(), 'contas de marketplace. Desconecte antes'],
        ];
        foreach ($used as $key => [$count, $hint]) {
            if ($limits[$key] !== null && $count > $limits[$key]) {
                return "Esta opção vai até {$limits[$key]}, e a loja tem {$count} {$hint}.";
            }
        }

        return null;
    }

    public function portal(BillingGateway $gateway): RedirectResponse
    {
        $subscription = Plans::subscription(ExecutionContext::current()->organization);
        abort_unless($subscription, 404);

        if (! $subscription->stripe_customer_id) {
            return redirect()->route('commerce.billing')->withErrors(['billing' => 'A loja ainda não tem assinatura no Stripe.']);
        }

        return redirect()->away($gateway->portalUrl($subscription->stripe_customer_id, route('commerce.billing')));
    }

    public function thanks(): RedirectResponse
    {
        return redirect()->route('commerce.billing')->with('status', 'Recebemos o seu pedido de assinatura. Assim que o Stripe confirmar o pagamento, a situação aparece aqui (costuma levar segundos).');
    }
}
