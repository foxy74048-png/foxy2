<?php

namespace App\Commerce\Http;

use App\Commerce\Accounts\AccountSync;
use App\Commerce\City\Review;
use App\Commerce\Insights\Export;
use App\Platform\Audit\Audit;
use App\Platform\Context\ExecutionContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Avaliações recebidas: a loja responde ou contesta (não apaga). */
class ReviewController
{
    public function index(Request $request): View|Response
    {
        $filters = $request->validate(['nota' => ['nullable', 'integer', 'between:1,5']]);
        $reviews = Review::with('order')->when($filters['nota'] ?? null, fn ($q, $n) => $q->where('rating', $n))->latest();

        if ($format = Export::requested($request)) {
            return (new Export('Avaliações'))->section(null, ['Data' => 'text', 'Pedido' => 'text', 'Cliente' => 'text', 'Nota' => 'text', 'Comentário' => 'text', 'Resposta' => 'text', 'Situação' => 'text'],
                $reviews->get()->map(fn (Review $r) => [$r->created_at->format('d/m/Y'), '#'.$r->order?->number, $r->author, (string) $r->rating, $r->comment, $r->reply, $r->situation()]))->download($format);
        }

        return view('commerce.reviews.index', [
            'reviews' => $reviews->paginate(30)->withQueryString(),
            'score' => Review::scores([ExecutionContext::current()->organization->getKey()])->first(),
            'filters' => $filters,
        ]);
    }

    public function reply(Request $request, Review $review): RedirectResponse
    {
        $data = $request->validate(['reply' => ['nullable', 'string', 'max:1000']], [], ['reply' => 'resposta']);
        $reply = trim((string) ($data['reply'] ?? '')) ?: null;
        $review->update(['reply' => $reply, 'replied_at' => $reply ? now() : null]);

        return back()->with('status', $reply ? 'Resposta publicada.' : 'Resposta apagada.');
    }

    public function report(Request $request, Review $review): RedirectResponse
    {
        $data = $request->validate(['report_reason' => ['required', 'string', 'max:300']], [], ['report_reason' => 'motivo']);
        $review->update(['reported_at' => now(), 'report_reason' => $data['report_reason']]);
        AccountSync::sync(ExecutionContext::current()->organization);
        Audit::record('commerce.review.reported', subject: $review);

        return back()->with('status', 'Avaliação enviada para a Foxy analisar. Ela continua visível até a decisão.');
    }
}
