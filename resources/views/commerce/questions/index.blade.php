<x-core::layout title="Perguntas" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>
    <x-slot:actions>@include('commerce.export.buttons') <form method="POST" action="{{ route('commerce.questions.refresh') }}" style="display:inline;">@csrf<button type="submit" class="secondary">Buscar agora</button></form></x-slot:actions>

    @include('commerce.status')

    <p class="muted" style="margin-top:0;">Perguntas dos compradores nos seus anúncios. Responder rápido vende mais: a resposta vai direto para o marketplace. Chegam sozinhas pelo aviso do canal e são conferidas a cada 10 minutos.</p>

    <div class="grid cards">
        @foreach (\App\Commerce\Channels\ChannelQuestion::STATUSES as $k => $label)
            <a class="card" href="{{ route('commerce.questions', array_filter(['situacao' => $k, 'conexao' => $filters['conexao'] ?? null])) }}" style="text-decoration:none;{{ $status === $k ? 'outline:2px solid var(--primary);' : '' }}"><div class="muted">{{ $label }}</div><h2 style="margin:4px 0;">{{ $counts[$k] ?? 0 }}</h2></a>
        @endforeach
    </div>

    @if ($connections->count() > 1)
        <form class="card filters-row" method="GET" action="{{ route('commerce.questions') }}" style="margin-top:16px;">
            <input type="hidden" name="situacao" value="{{ $status }}">
            <div><label for="conexao">Conta</label><select id="conexao" name="conexao"><option value="">Todas</option>@foreach ($connections as $c)<option value="{{ $c->id }}" @selected(($filters['conexao'] ?? '') === $c->id)>{{ $c->label() }} · {{ $c->name }}</option>@endforeach</select></div>
            <div class="actions"><button type="submit">Filtrar</button></div>
        </form>
    @endif

    <div class="stack" style="margin-top:16px;">
        @forelse ($questions as $question)
            <div class="card">
                <div class="helper">{{ $question->connection->label() }} · {{ $question->asked_at?->format('d/m/Y H:i') }}
                    @if ($question->listing) · <a href="{{ route('commerce.listings.edit', $question->listing) }}">{{ $question->listing->title }}</a> @else · anúncio {{ $question->external_item_id }} @endif
                    @if ($question->status === 'open' && $question->asked_at?->lt(now()->subHours(12))) · <span class="badge">há mais de 12 h</span> @endif
                </div>
                <p style="margin:8px 0;"><strong>{{ $question->text }}</strong></p>
                @if ($question->status === 'open')
                    <form method="POST" action="{{ route('commerce.questions.answer', $question) }}">
                        @csrf
                        <label for="a-{{ $question->id }}">Resposta</label>
                        <textarea id="a-{{ $question->id }}" name="answer" rows="2" maxlength="2000" required></textarea>
                        @if ($question->error)<div class="helper">Última tentativa: {{ $question->error }}</div>@endif
                        <div class="actions" style="margin-top:8px;"><button type="submit">Responder</button></div>
                    </form>
                @elseif ($question->answer)
                    <div class="helper">Resposta{{ $question->answerer ? ' de '.$question->answerer->name : '' }}{{ $question->answered_at ? ' em '.$question->answered_at->format('d/m/Y H:i') : '' }}:</div>
                    <p style="margin:4px 0;">{{ $question->answer }}</p>
                @endif
            </div>
        @empty
            <div class="card"><div class="empty">Nenhuma pergunta aqui. @if ($status === 'open')Tudo respondido.@endif</div></div>
        @endforelse
    </div>

    <div style="margin-top:16px;">{{ $questions->links() }}</div>
</x-core::layout>
