@if ($reviews->isNotEmpty())
    <section style="margin-top:32px;">
        <h2 style="font-size:1.2rem;">Quem comprou avaliou: {{ $score['average'] }} de 5 <span class="muted">({{ $score['count'] }})</span></h2>
        <div class="grid">
            @foreach ($reviews as $r)
                <div class="card">
                    <strong>{{ $r->rating }} de 5</strong> <span class="muted">{{ $r->author }}, {{ $r->created_at->format('d/m/Y') }}</span>
                    @if ($r->comment)<div style="white-space:pre-line;">{{ $r->comment }}</div>@endif
                    @if ($r->reply)<div class="muted" style="margin-top:8px;white-space:pre-line;"><strong>Resposta da loja:</strong> {{ $r->reply }}</div>@endif
                </div>
            @endforeach
        </div>
    </section>
@endif
