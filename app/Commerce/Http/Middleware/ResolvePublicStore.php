<?php

namespace App\Commerce\Http\Middleware;

use App\Commerce\Billing\Plans;
use App\Commerce\Stores\Store;
use App\Platform\Billing\Subscription;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Loja própria (pública, sem login): acha a loja pelo slug e monta o contexto dela. Só loja publicada; loja
 * suspensa ou com assinatura vencida mostra "indisponível". Daqui para frente o escopo filtra pela loja achada.
 */
class ResolvePublicStore
{
    public function __construct(private ContextStore $contexts) {}

    /** $mode "portal": link da maleta, que vale mesmo com a loja (vitrine) fora do ar. */
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $store = Store::withoutGlobalScopes()->with('organization.integration')->where('slug', (string) $request->route('slug'))->first();
        abort_unless($store && ($mode === 'portal' || $store->isPublished()), 404);

        $this->contexts->set(ExecutionContext::forSystem($store->organization, 'storefront'));
        $subscription = Plans::subscription($store->organization);
        if ($store->organization->status === 'suspended' || ($subscription?->access() ?? Subscription::READ_ONLY) === Subscription::READ_ONLY) {
            $this->contexts->forget();

            return response()->view('storefront.unavailable', ['store' => $store], 503);
        }

        $request->attributes->set('storefront.store', $store);
        view()->share('store', $store);

        // Veio do Commerce da Cidade: lembra na visita, para o pedido contar de onde veio.
        if ($store->inCity() && $request->query('via') === 'cidade') {
            $request->session()->put('commerce_via.'.$store->id, 'cidade');
        }
        $request->attributes->set('storefront.via', $store->inCity() ? $request->session()->get('commerce_via.'.$store->id) : null);

        try {
            return $next($request);
        } finally {
            $this->contexts->forget();
        }
    }
}
