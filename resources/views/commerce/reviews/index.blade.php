<x-core::layout title="Avaliações" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>
    <x-slot:actions>@include('commerce.export.buttons')</x-slot:actions>
    @include('commerce.status')

    <p class="muted" style="margin-top:0;">Só avalia quem comprou pela sua loja e teve o pedido concluído. No pedido concluído há o botão "Pedir avaliação pelo WhatsApp".</p>
    <div class="card">
        <div class="muted">Nota da loja</div><h2 style="margin:4px 0;">{{ $score ? $score['average'].' de 5' : 'Ainda sem nota' }}</h2>
        @if ($score)<div class="helper">{{ $score['count'] }} {{ $score['count'] === 1 ? 'avaliação' : 'avaliações' }}</div>@endif
    </div>
    <form class="card filters-row" method="GET" action="{{ route('commerce.reviews') }}" style="margin-top:16px;">
        <div><label for="nota">Nota</label><select id="nota" name="nota"><option value="">Todas</option>@foreach ([5, 4, 3, 2, 1] as $n)<option value="{{ $n }}" @selected((int) ($filters['nota'] ?? 0) === $n)>{{ $n }}</option>@endforeach</select></div>
        <div class="actions"><button type="submit">Filtrar</button></div>
    </form>

    <div class="stack" style="margin-top:16px;">
        @forelse ($reviews as $r)
            <div class="card stack">
                <div><strong>{{ $r->rating }} de 5</strong> · {{ $r->author }} · <a href="{{ route('commerce.orders.show', $r->order_id) }}">pedido #{{ $r->order?->number }}</a> · {{ $r->created_at->format('d/m/Y') }} <span class="badge">{{ $r->situation() }}</span></div>
                @if ($r->comment)<div style="white-space:pre-line;">{{ $r->comment }}</div>@endif
                <form method="POST" action="{{ route('commerce.reviews.reply', $r) }}">
                    @csrf
                    <label for="r-{{ $r->id }}">Sua resposta (aparece para todos)</label>
                    <textarea id="r-{{ $r->id }}" name="reply" rows="2" maxlength="1000">{{ $r->reply }}</textarea>
                    <div class="actions" style="margin-top:8px;"><button type="submit">Salvar resposta</button></div>
                </form>
                @if (! $r->reported_at && ! $r->hidden_at)
                    <form method="POST" action="{{ route('commerce.reviews.report', $r) }}" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap;">
                        @csrf
                        <div style="flex:1 1 260px;"><label for="m-{{ $r->id }}">É ofensiva ou falsa? Conte o motivo</label><input id="m-{{ $r->id }}" name="report_reason" maxlength="300" required></div>
                        <button type="submit" class="secondary">Contestar</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="card"><div class="empty">Nenhuma avaliação aqui.</div></div>
        @endforelse
    </div>
    <div style="margin-top:16px;">{{ $reviews->links() }}</div>
</x-core::layout>
