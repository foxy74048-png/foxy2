<?php

namespace App\Commerce\Console;

use App\Commerce\Accounts\AccountSync;
use App\Commerce\Billing\Plans;
use App\Commerce\City\Review;
use App\Commerce\Commerce;
use App\Commerce\Stores\Store;
use App\Commerce\Support\SupportReplyNotification;
use App\Platform\Audit\Audit;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use App\Platform\Memberships\Membership;
use App\Platform\Organizations\Organization;
use App\Platform\Products\ProductCommand;
use App\Platform\Products\ProductTicket;
use Illuminate\Console\Command;
use Throwable;

/**
 * Executa o que o Foxy Admin pediu para lojas do Commerce (docs/08, seção 3.1). Mesmo app: lê os comandos
 * direto, sem a API que o Foxy Studio usa, mas com o mesmo ciclo (pendente → feito/falhou, com resultado).
 */
class RunAdminCommands extends Command
{
    protected $signature = 'commerce:comandos';

    protected $description = 'Executa as ações do Foxy Admin nas lojas do Foxy Commerce';

    public function handle(ContextStore $contexts): int
    {
        $commands = ProductCommand::with('account')
            ->where('integration_id', Commerce::integration()->getKey())
            ->where('status', 'pendente')
            ->orderBy('created_at')->limit(50)->get();

        foreach ($commands as $command) {
            $command->update(['status' => 'enviado', 'picked_at' => now()]);
            $organization = Organization::where('integration_id', $command->integration_id)
                ->where('external_ref', $command->account?->external_ref)->first();

            try {
                [$ok, $message] = $organization
                    ? $contexts->run(ExecutionContext::forSystem($organization, 'foxy_admin'), fn () => $this->apply($command, $organization))
                    : [false, 'Loja não encontrada no Commerce.'];
            } catch (Throwable $e) {
                report($e);
                [$ok, $message] = [false, 'Erro ao executar. Veja o log do servidor.'];
            }

            $command->update(['status' => $ok ? 'feito' : 'falhou', 'result' => $message, 'done_at' => now()]);
            if ($organization) {
                AccountSync::sync($organization->fresh());
            }
        }

        return self::SUCCESS;
    }

    /** @return array{0: bool, 1: string} */
    private function apply(ProductCommand $command, Organization $organization): array
    {
        $subscription = Plans::subscription($organization);
        $payload = $command->payload ?? [];

        $result = match ($command->type) {
            'account.extend_trial' => $this->extendTrial($subscription, (int) ($payload['days'] ?? 0)),
            'account.suspend' => tap([true, 'Loja suspensa.'], fn () => $organization->update(['status' => 'suspended'])),
            'account.unsuspend' => tap([true, 'Loja reativada.'], fn () => $organization->update(['status' => 'active'])),
            'account.founder' => $this->founder($subscription, ! empty($payload['active'])),
            'account.fox_credits' => [false, 'A raposa ainda não chegou ao Foxy Commerce.'],
            'city.approve' => $this->city('approved'),
            'city.refuse' => $this->city('refused', $payload['reason'] ?? null),
            'city.hide_review', 'city.keep_review' => $this->review((string) ($payload['review_id'] ?? ''), $command->type === 'city.hide_review'),
            'support.reply' => $this->reply($command, $organization),
            default => [false, 'Ação desconhecida.'],
        };

        Audit::record('commerce.admin.'.$command->type, $result[0] ? 'ok' : 'denied', $organization, ['command' => $command->id]);

        return $result;
    }

    /** Resposta do Admin a um chamado da loja: grava no chamado e avisa o dono por e-mail. */
    private function reply(ProductCommand $command, Organization $organization): array
    {
        $p = $command->payload ?? [];
        $ticket = ProductTicket::where('integration_id', $command->integration_id)->where('product_account_id', $command->product_account_id)
            ->where('external_id', (string) ($p['ticket_id'] ?? ''))->first();
        if (! $ticket || blank($p['message'] ?? null)) {
            return [false, 'Chamado não encontrado nesta loja.'];
        }

        $ticket->update(['admin_response' => $p['message'], 'status' => in_array($p['status'] ?? '', ['answered', 'closed'], true) ? $p['status'] : 'answered', 'responded_at' => now()]);
        Membership::active()->where('organization_id', $organization->getKey())->where('role', 'owner')->with('user')->get()
            ->each(fn (Membership $m) => $m->user->notify(new SupportReplyNotification($ticket)));

        return [true, 'Resposta entregue na loja.'];
    }

    /** Entrada (ou saída) da loja no Commerce da Cidade. Só vale para quem pediu para participar. */
    private function city(string $status, ?string $note = null): array
    {
        $store = Store::first();
        if (! $store?->city_status) {
            return [false, 'A loja não pediu para participar do Commerce da Cidade.'];
        }
        $store->update(['city_status' => $status, 'city_note' => $note]);

        return [true, $status === 'approved' ? 'Loja liberada no catálogo de '.$store->cityLabel().'.' : 'Loja fora do Commerce da Cidade.'];
    }

    /** Decisão sobre uma avaliação que a loja contestou. */
    private function review(string $id, bool $hide): array
    {
        $review = Review::find($id);
        if (! $review) {
            return [false, 'Avaliação não encontrada nesta loja.'];
        }
        $review->update(['hidden_at' => $hide ? now() : null, 'reported_at' => null]);

        return [true, $hide ? 'Avaliação escondida.' : 'Avaliação mantida.'];
    }

    private function extendTrial($subscription, int $days): array
    {
        if (! $subscription || $days < 1) {
            return [false, 'Sem assinatura ou número de dias inválido.'];
        }
        if ($subscription->isPaying()) {
            return [false, 'A loja já paga pelo Stripe: o teste não se aplica.'];
        }

        $from = $subscription->trial_ends_at?->isFuture() ? $subscription->trial_ends_at : now();
        $subscription->update(['trial_ends_at' => $from->copy()->addDays($days), 'status' => 'trialing']);

        return [true, 'Teste vai até '.$subscription->trial_ends_at->format('d/m/Y').'.'];
    }

    private function founder($subscription, bool $active): array
    {
        if (! $subscription) {
            return [false, 'Sem assinatura.'];
        }

        $subscription->update(['founder_at' => $active ? ($subscription->founder_at ?? now()) : null]);

        return [true, $active ? 'Parceiro Fundador ativado: uso completo sem cobrança.' : 'Parceiro Fundador desativado.'];
    }
}
