{{-- Menu do app do lojista. Os módulos entram aqui conforme as fatias de docs/09 (seção 11). --}}
<div class="core-nav-title">{{ $currentStore->name }}</div>
@php
$menu = collect([
    // rota, telas em que fica marcado, ícone, nome, permissões (basta uma), aparece no menu simples
    ['commerce.dashboard', ['commerce.dashboard'], 'home', 'Painel', [], true],
    ['commerce.reports', ['commerce.reports*'], 'sparkles', 'Relatórios', ['commerce.reports.view'], false],
    ['commerce.orders', ['commerce.orders*'], 'send', 'Pedidos', ['commerce.orders.manage'], true],
    ['commerce.returns', ['commerce.returns*'], 'copy', 'Devoluções', ['commerce.orders.manage'], false],
    ['commerce.fulfillment', ['commerce.fulfillment*'], 'send', 'Expedição', ['commerce.orders.manage'], false],
    ['commerce.couriers', ['commerce.couriers*'], 'send', 'Entregadores e fretes', ['commerce.orders.manage'], true],
    ['commerce.city-requests', ['commerce.city-requests*'], 'sparkles', 'Estão procurando', ['commerce.orders.manage'], true],
    ['commerce.customers', ['commerce.customers*'], 'users', 'Clientes', ['commerce.orders.manage'], true],
    ['commerce.consignments', ['commerce.consignments*'], 'copy', 'Consignação (maletas)', ['commerce.orders.manage'], false],
    ['commerce.selections', ['commerce.selections*'], 'send', 'Seleções para clientes', ['commerce.orders.manage'], false],
    ['commerce.finance', ['commerce.finance*'], 'wallet', 'Financeiro', ['commerce.finance.manage'], true],
    ['commerce.whatsapp', ['commerce.whatsapp*'], 'send', 'WhatsApp', ['commerce.finance.manage'], false],
    ['commerce.products', ['commerce.products*'], 'copy', 'Produtos', ['commerce.catalog.view'], true],
    ['commerce.categories', ['commerce.categories*'], 'settings', 'Categorias', ['commerce.catalog.view'], false],
    ['commerce.listings', ['commerce.listings*'], 'sparkles', 'Anúncios', ['commerce.channels.manage'], false],
    ['commerce.questions', ['commerce.questions*'], 'send', 'Perguntas', ['commerce.channels.manage'], false],
    ['commerce.channels', ['commerce.channels*'], 'home', 'Marketplaces', ['commerce.channels.manage'], false],
    ['commerce.stock', ['commerce.stock*', 'commerce.supply*'], 'calendar', 'Estoque', ['commerce.stock.view'], false],
    ['commerce.imports', ['commerce.imports*'], 'copy', 'Importar planilhas e fotos', ['commerce.catalog.manage', 'commerce.finance.manage'], false],
    ['commerce.fiscal.settings', ['commerce.fiscal.*'], 'settings', 'Nota fiscal', ['commerce.store.manage'], false],
    ['commerce.store.settings', ['commerce.store.*'], 'home', 'Loja própria', ['commerce.store.manage'], true],
    ['commerce.reviews', ['commerce.reviews*'], 'sparkles', 'Avaliações', ['commerce.store.manage'], false],
    ['commerce.team', ['commerce.team*'], 'users', 'Equipe', ['commerce.team.view'], false],
    ['commerce.billing', ['commerce.billing*'], 'wallet', 'Assinatura', ['commerce.billing.manage'], true],
    ['commerce.support', ['commerce.support*'], 'send', 'Suporte', [], true],
])->filter(fn ($i) => ! $i[4] || collect($i[4])->contains(fn ($p) => \App\Commerce\Access::allows($currentMembership, $p)));
[$essential, $more] = $currentStore->simple_menu ? $menu->partition(fn ($i) => $i[5]) : [$menu, collect()];
@endphp
@foreach ($essential as [$to, $on, $icon, $label])
    <x-core::nav-link href="{{ route($to) }}" :active="request()->routeIs(...$on)" :icon="$icon">{{ $label }}</x-core::nav-link>
@endforeach
@if ($more->isNotEmpty())
    <details @if (request()->routeIs(...$more->flatMap(fn ($i) => $i[1]))) open @endif>
        <summary style="padding:10px 12px;cursor:pointer;font-weight:600;">Mais opções ({{ $more->count() }})</summary>
        @foreach ($more as [$to, $on, $icon, $label])
            <x-core::nav-link href="{{ route($to) }}" :active="request()->routeIs(...$on)" :icon="$icon">{{ $label }}</x-core::nav-link>
        @endforeach
    </details>
@endif
@if ($storeCount > 1)
    <x-core::nav-link href="{{ route('commerce.stores.choose') }}" icon="copy">Trocar de loja</x-core::nav-link>
@endif
<div class="core-nav-title">{{ auth()->user()->name }}</div>
<div class="helper" style="padding:0 12px 8px;">{{ \App\Commerce\Access::label($currentMembership->role) }}</div>
<x-core::nav-link href="{{ route('commerce.profile') }}" :active="request()->routeIs('commerce.profile*')" icon="settings">Meu perfil</x-core::nav-link>
@if (\App\Commerce\Access::allows($currentMembership, 'commerce.store.manage'))
    <form method="POST" action="{{ route('commerce.store.menu') }}" style="margin-top:12px;">@csrf<input type="hidden" name="simple" value="{{ $currentStore->simple_menu ? 0 : 1 }}"><button type="submit" class="button secondary" style="width:100%;">{{ $currentStore->simple_menu ? 'Mostrar o menu completo' : 'Usar o menu simples' }}</button></form>
@endif
<form method="POST" action="{{ route('commerce.logout') }}" style="margin-top:12px;">
    @csrf
    <button type="submit" class="button secondary" style="width:100%;">Sair</button>
</form>
{{-- Janela da raposa (Foxy AI) em todas as telas do app, quando a raposa do Commerce estiver publicada. --}}
@if (\App\Commerce\Assistant\CommerceFox::isReady())
    @php($foxWidget = rescue(fn () => app(\App\Commerce\Assistant\CommerceFox::class)->widget($currentMembership->organization, auth()->user()), null, false))
    @if ($foxWidget && $foxWidget['assistant'])
        <link rel="stylesheet" href="/core/foxy-assistant.css">
        <script src="/core/foxy-assistant.js" defer></script>
        <script>
        document.addEventListener('DOMContentLoaded', () => {
            const reports = @json(\App\Commerce\Access::allows($currentMembership, 'commerce.reports.view'));
            FoxyAssistant.mount({
                endpoint: @json(route('commerce.fox.message')),
                resetEndpoint: @json(route('commerce.fox.reset')),
                csrfToken: document.querySelector('meta[name=csrf-token]').content,
                assistant: @json($foxWidget['assistant']),
                launcher: 'icon',
                getPage: () => document.title,
                suggestions: reports
                    ? ['Quanto vendi este mês e em qual canal?', 'O que está com estoque baixo?', 'Tem anúncio com erro?', 'Escreva um título e uma descrição de anúncio para um produto meu']
                    : ['Quais pedidos estão para separar?', 'Como registro uma venda do WhatsApp?', 'O que está com estoque baixo?'],
                setup: { endpoint: @json(route('commerce.fox.setup')), required: @json($foxWidget['setup']['required']), foxes: @json($foxWidget['setup']['foxes']), visuals: @json($foxWidget['setup']['visuals']) },
            });
        });
        </script>
    @endif
@endif
{{-- Botões "+ ..." (commerce._add) e links com #id: abrem o formulário da página, rolam até ele e focam o 1º campo. --}}
<script>
(function () {
    function openForm(id) {
        var el = document.getElementById(id);
        if (!el) return false;
        if (el.tagName === 'DETAILS') el.open = true;
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        setTimeout(function () { var f = el.querySelector('input:not([type=hidden]):not([type=checkbox]),select,textarea'); if (f) f.focus({ preventScroll: true }); }, 400);
        return true;
    }
    document.addEventListener('click', function (e) {
        var a = e.target.closest('[data-add-target]');
        if (a && openForm(a.getAttribute('data-add-target'))) { e.preventDefault(); history.replaceState(null, '', '#' + a.getAttribute('data-add-target')); }
    });
    document.addEventListener('DOMContentLoaded', function () { if (location.hash.length > 1) openForm(location.hash.slice(1)); });
})();
</script>
