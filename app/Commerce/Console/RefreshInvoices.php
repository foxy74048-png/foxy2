<?php

namespace App\Commerce\Console;

use App\Commerce\Channels\ChannelSync;
use App\Commerce\Fiscal\FiscalDocument;
use App\Commerce\Fiscal\FiscalError;
use App\Commerce\Fiscal\FiscalService;
use Illuminate\Console\Command;

/**
 * Notas emitidas pelo Foxy (a cada 2 min): consulta as que estão processando e tenta de novo mandar ao
 * marketplace as autorizadas que o canal recusou (até 7 dias).
 */
class RefreshInvoices extends Command
{
    protected $signature = 'commerce:notas';

    protected $description = 'Consulta as NF-e em processamento e reenvia ao marketplace as que faltam';

    public function handle(FiscalService $fiscal, ChannelSync $sync): int
    {
        FiscalDocument::withoutGlobalScopes()->where('source', 'foxy')
            ->where(fn ($q) => $q->where('status', 'processing')
                ->orWhere(fn ($q) => $q->where('status', 'authorized')->whereNull('sent_to_channel_at')->whereNotNull('channel_error')->where('updated_at', '>=', now()->subDays(7))))
            ->orderBy('updated_at')->limit(200)->get()
            ->each(function (FiscalDocument $doc) use ($fiscal, $sync) {
                $sync->as($doc->organization_id, 'notas', function () use ($doc, $fiscal) {
                    $document = FiscalDocument::findOrFail($doc->id);
                    try {
                        $document->status === 'processing' ? $fiscal->refresh($document) : $fiscal->sendToChannel($document);
                    } catch (FiscalError $e) {
                        $document->touch(); // tenta de novo na próxima volta
                    }
                });
            });

        return self::SUCCESS;
    }
}
