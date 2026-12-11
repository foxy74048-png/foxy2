<x-core::layout title="Anúncios para ligar" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>
    <x-slot:actions>@include('commerce.export.buttons') <a class="button secondary" href="{{ route('commerce.listings') }}">Voltar aos anúncios</a></x-slot:actions>
    @php($money = fn ($c) => \App\Commerce\Catalog\Money::format($c))
    @php($state = $filters['situacao'] ?? 'pending')

    @include('commerce.status')

    <p class="muted" style="margin-top:0;">Anúncios que já existiam no marketplace e cujo SKU o Foxy não reconheceu. Ligue cada um a um produto (as variações se acham pelo SKU ou pelos valores, ex.: P / Azul), crie o produto a partir do anúncio ou ignore. Para trazer de novo, use Marketplaces › "Trazer anúncios".</p>

    <div class="grid cards">
        @foreach (\App\Commerce\Channels\ListingImport::STATES as $k => $label)
            <a class="card" href="{{ route('commerce.listings.imports', array_filter(['situacao' => $k, 'conexao' => $filters['conexao'] ?? null])) }}" style="text-decoration:none;{{ $state === $k ? 'outline:2px solid var(--primary);' : '' }}"><div class="muted">{{ $label }}</div><h2 style="margin:4px 0;">{{ $counts[$k] ?? 0 }}</h2></a>
        @endforeach
    </div>

    @if ($connections->count() > 1)
        <form class="card filters-row" method="GET" action="{{ route('commerce.listings.imports') }}" style="margin-top:16px;">
            <input type="hidden" name="situacao" value="{{ $state }}">
            <div><label for="conexao">Conta</label><select id="conexao" name="conexao"><option value="">Todas</option>@foreach ($connections as $c)<option value="{{ $c->id }}" @selected(($filters['conexao'] ?? '') === $c->id)>{{ $c->label() }} · {{ $c->name }}</option>@endforeach</select></div>
            <div class="actions"><button type="submit">Filtrar</button></div>
        </form>
    @endif

    <div class="stack" style="margin-top:16px;">
        @forelse ($imports as $import)
            <div class="card">
                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;">
                    <div>
                        <strong>{{ $import->title }}</strong>
                        <div class="helper">{{ $import->connection->label() }} · {{ $import->external_id }} · {{ $money($import->price_cents) }}
                            @if ($import->fulfillment === 'full') · <span class="badge">Full</span>@endif
                            @if ($import->channel_status === 'paused') · pausado no canal @endif
                            @if ($import->permalink) · <a href="{{ $import->permalink }}" target="_blank" rel="noopener noreferrer">ver no canal</a>@endif
                        </div>
                    </div>
                    <span class="badge">{{ \App\Commerce\Channels\ListingImport::STATES[$import->state] }}</span>
                </div>
                <div class="helper" style="margin-top:6px;">
                    @foreach ($import->variations as $v){{ \App\Commerce\Channels\ListingImporter::variationLabel($v) }}: {{ $v['quantity'] ?? 0 }} no ar @if (! $loop->last) · @endif @endforeach
                </div>
                @if ($import->state === 'pending')
                    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;margin-top:10px;">
                        <form method="POST" action="{{ route('commerce.listings.imports.link', $import) }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;">
                            @csrf
                            <div><label for="p-{{ $import->id }}">Ligar ao produto</label><select id="p-{{ $import->id }}" name="product_id" required><option value="">Escolha…</option>@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
                            <div><label for="s-{{ $import->id }}">Estoque que vale</label><select id="s-{{ $import->id }}" name="stock_source"><option value="foxy">O do Foxy</option><option value="canal">O que está no ar</option></select></div>
                            <button type="submit">Ligar</button>
                        </form>
                        @if (\App\Commerce\Access::allows($currentMembership, 'commerce.catalog.manage'))
                            <form method="POST" action="{{ route('commerce.listings.imports.create', $import) }}">@csrf<button type="submit" class="secondary">Criar produto com este anúncio</button></form>
                        @endif
                        <form method="POST" action="{{ route('commerce.listings.imports.ignore', $import) }}" style="margin-left:auto;">@csrf<button type="submit" class="secondary">Ignorar</button></form>
                    </div>
                @endif
            </div>
        @empty
            <div class="card"><div class="empty">Nada aqui. @if ($state === 'pending')Todos os anúncios trazidos já estão ligados.@endif</div></div>
        @endforelse
    </div>
    <div style="margin-top:12px;">{{ $imports->links() }}</div>
</x-core::layout>
