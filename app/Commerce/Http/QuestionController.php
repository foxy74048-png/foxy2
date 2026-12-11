<?php

namespace App\Commerce\Http;

use App\Commerce\Channels\ChannelConnection;
use App\Commerce\Channels\ChannelError;
use App\Commerce\Channels\ChannelQuestion;
use App\Commerce\Channels\ChannelSync;
use App\Commerce\Insights\Export;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Perguntas dos compradores nos anúncios dos marketplaces, respondidas daqui (docs/09, seção 14).
 */
class QuestionController
{
    public function __construct(private ChannelSync $sync) {}

    public function index(Request $request): View|Response
    {
        $filters = $request->validate(['conexao' => ['nullable', 'string', 'max:30'], 'situacao' => ['nullable', Rule::in(array_keys(ChannelQuestion::STATUSES))]]);
        $status = $filters['situacao'] ?? 'open';
        $questions = ChannelQuestion::with(['connection', 'listing.product'])
            ->where('status', $status)
            ->when($filters['conexao'] ?? null, fn ($q, $c) => $q->where('connection_id', $c))
            ->orderBy('asked_at', $status === 'open' ? 'asc' : 'desc');

        if ($format = Export::requested($request)) {
            return (new Export('Perguntas dos marketplaces'))
                ->section(null, ['Data' => 'text', 'Canal' => 'text', 'Anúncio' => 'text', 'Pergunta' => 'text', 'Resposta' => 'text', 'Situação' => 'text'],
                    $questions->get()->map(fn (ChannelQuestion $q) => [$q->asked_at?->format('d/m/Y H:i'), $q->connection->label(),
                        $q->listing?->title ?? $q->external_item_id, $q->text, $q->answer, ChannelQuestion::STATUSES[$q->status]]))
                ->download($format);
        }

        return view('commerce.questions.index', [
            'questions' => $questions->paginate(30)->withQueryString(),
            'connections' => ChannelConnection::where('status', '!=', 'disconnected')->get(),
            'counts' => ChannelQuestion::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'filters' => $filters,
            'status' => $status,
        ]);
    }

    public function answer(Request $request, ChannelQuestion $question): RedirectResponse
    {
        $data = $request->validate(['answer' => ['required', 'string', 'min:2', 'max:2000']], [], ['answer' => 'resposta']);
        if ($question->status !== 'open') {
            throw ValidationException::withMessages(['answer' => 'Esta pergunta já foi respondida ou encerrada no canal.']);
        }

        try {
            $this->sync->answer($question, trim($data['answer']), $request->user()?->id);
        } catch (ChannelError $e) {
            return back()->withInput()->withErrors(['answer' => 'O canal não aceitou a resposta: '.$e->getMessage()]);
        }

        return back()->with('status', 'Resposta enviada ao comprador.');
    }

    /** Busca agora no canal as perguntas sem resposta (além dos avisos e da conferência a cada 10 min). */
    public function refresh(): RedirectResponse
    {
        $found = 0;
        foreach (ChannelConnection::where('status', 'active')->get() as $connection) {
            $found += rescue(fn () => $this->sync->syncQuestions($connection), 0);
        }

        return back()->with('status', $found ? "{$found} perguntas sem resposta nos canais." : 'Nenhuma pergunta nova sem resposta.');
    }
}
