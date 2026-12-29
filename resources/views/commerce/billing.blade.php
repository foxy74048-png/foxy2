<x-core::layout title="Assinatura" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>

    @include('commerce.status')

    <div class="card">
        <h3 style="margin-top:0;">Situação</h3>
        @if ($subscription->isFounder())
            <p style="margin:0;"><span class="badge success">Parceiro Fundador</span> Uso completo, sem cobrança.</p>
        @elseif ($subscription->isPaying())
            <p style="margin:0;">
                <span @class(['badge', 'success' => ! $subscription->isPastDue(), 'danger' => $subscription->isPastDue()])>{{ $subscription->isPastDue() ? 'Pagamento atrasado' : 'Ativa' }}</span>
                Plano <strong>{{ \App\Commerce\Billing\Plans::name($subscription->plan) }}</strong>
                @if ($subscription->product_packs) + {{ $subscription->product_packs }} {{ $subscription->product_packs === 1 ? 'pacote' : 'pacotes' }} de produtos @endif
                · {{ \App\Commerce\Billing\Plans::money(\App\Commerce\Billing\Plans::monthlyCents((string) $subscription->plan, $subscription->product_packs)) }}/mês
                @if ($subscription->current_period_end)
                    · {{ $subscription->cancel_at_period_end ? 'termina em' : 'renova em' }} {{ $subscription->current_period_end->format('d/m/Y') }}
                @endif
            </p>
            @if ($subscription->trial_ends_at?->isFuture())<p class="helper">A primeira cobrança acontece quando o teste grátis acabar, em {{ $subscription->trial_ends_at->format('d/m/Y') }}.</p>@endif
        @elseif ($subscription->inTrial())
            <p style="margin:0;"><span class="badge">Teste grátis</span> até {{ $subscription->trial_ends_at->format('d/m/Y') }} ({{ $subscription->trialDaysLeft() }} {{ $subscription->trialDaysLeft() === 1 ? 'dia' : 'dias' }}). Assinando agora, a cobrança só começa quando o teste acabar.</p>
        @else
            <p style="margin:0;"><span class="badge danger">Sem assinatura</span> A loja está só para consulta até você assinar.</p>
        @endif

        <p class="helper">Produtos ativos: <strong>{{ number_format($products, 0, ',', '.') }}</strong>{{ $productLimit === null ? ' (sem limite)' : ' de '.number_format($productLimit, 0, ',', '.') }}.</p>

        @if ($subscription->stripe_customer_id)
            <form method="POST" action="{{ route('commerce.billing.portal') }}" style="margin-top:12px;">
                @csrf
                <button type="submit" class="secondary">Gerenciar assinatura (cartão, faturas, cancelar)</button>
            </form>
        @endif
    </div>

    @if ($subscription->isPaying())
        <form class="card stack" method="POST" action="{{ route('commerce.billing.change') }}" style="margin-top:16px;" data-billing>
            @csrf
            <h3 style="margin:0;">Mudar plano ou número de produtos</h3>
            <div><label for="plan">Plano</label><select id="plan" name="plan">@foreach ($plans as $key => $plan)<option value="{{ $key }}" data-cents="{{ $plan['price_cents'] }}" data-products="{{ $plan['limits']['products'] }}" @selected(old('plan', $subscription->plan) === $key)>{{ $plan['name'] }} · {{ \App\Commerce\Billing\Plans::priceLabel($key) }}</option>@endforeach</select></div>
            @include('commerce.billing-packs', ['id' => 'packs', 'value' => old('packs', $subscription->product_packs)])
            <p style="margin:0;" data-total aria-live="polite"></p>
            <div><button type="submit">Salvar mudança</button></div>
            <p class="helper" style="margin:0;">Vale na hora. A diferença dos dias que faltam no mês é somada ou descontada na próxima fatura.</p>
        </form>
    @endif

    @unless ($subscription->isPaying() || $subscription->isFounder())
        <div class="grid cards" style="margin-top:16px;">
            @foreach ($plans as $key => $plan)
                <form class="card stack" method="POST" action="{{ route('commerce.billing.checkout') }}" data-billing data-cents="{{ $plan['price_cents'] }}" data-products="{{ $plan['limits']['products'] }}">
                    @csrf
                    <input type="hidden" name="plan" value="{{ $key }}">
                    <h3 style="margin:0;">{{ $plan['name'] }}</h3>
                    <div style="font-size:1.4rem;font-weight:700;">{{ \App\Commerce\Billing\Plans::priceLabel($key) }}</div>
                    <ul style="margin:0;padding-left:20px;line-height:1.8;">
                        <li>{{ $plan['limits']['users'] === null ? 'Equipe sem limite' : 'Até '.$plan['limits']['users'].' pessoas na equipe' }}</li>
                        <li>{{ $plan['limits']['products'] === null ? 'Produtos sem limite' : 'Até '.number_format($plan['limits']['products'], 0, ',', '.').' produtos' }}</li>
                        <li>{{ $plan['limits']['channels'] === null ? 'Todos os marketplaces' : ($plan['limits']['channels'] === 0 ? 'Commerce da Cidade, loja própria e balcão, sem marketplaces' : ($plan['limits']['channels'] === 1 ? '1 marketplace conectado' : 'Até '.$plan['limits']['channels'].' marketplaces conectados')) }}</li>
                    </ul>
                    @if ($plan['limits']['products'] !== null)
                        @include('commerce.billing-packs', ['id' => 'packs-'.$key, 'value' => 0])
                        <p style="margin:0;" data-total aria-live="polite"></p>
                    @endif
                    <button type="submit">Assinar o {{ $plan['name'] }}</button>
                </form>
            @endforeach
        </div>
        <p class="helper" style="margin-top:12px;">O pagamento é feito na página segura do Stripe. A Foxy não vê nem guarda os dados do cartão.</p>
    @endunless

    <script>
        // Mostra o total antes de confirmar. O valor cobrado é sempre o do Stripe.
        document.querySelectorAll('[data-billing]').forEach((form) => {
            const plan = form.querySelector('select[name=plan]'), packs = form.querySelector('[name=packs]'), total = form.querySelector('[data-total]');
            if (!packs || !total) return;
            const show = () => {
                const source = plan ? plan.selectedOptions[0].dataset : form.dataset, unlimited = source.products === '';
                packs.closest('[data-packs]').hidden = unlimited;
                const n = unlimited ? 0 : Math.max(0, parseInt(packs.value, 10) || 0);
                const money = ((Number(source.cents) + n * {{ $pack['price_cents'] }}) / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
                total.textContent = 'Total: ' + money + ' por mês, ' + (unlimited ? 'produtos sem limite.' : 'até ' + (Number(source.products) + n * {{ $pack['products'] }}).toLocaleString('pt-BR') + ' produtos.');
            };
            form.addEventListener('input', show);
            show();
        });
    </script>
</x-core::layout>
