<?php

namespace App\Commerce\Channels;

use App\Commerce\Catalog\Variant;
use App\Commerce\Finance\FinanceService;
use App\Commerce\Finance\Receivable;
use App\Commerce\Fiscal\FiscalDocument;
use App\Commerce\Fiscal\NfeXml;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Customer;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderService;
use App\Platform\Audit\Audit;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use App\Platform\Organizations\Organization;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tudo o que vai e volta entre o Foxy e os marketplaces (docs/09, seção 6.2), sempre pelo conector do canal.
 * Roda dentro do contexto da loja dona da conexão.
 */
class ChannelSync
{
    public function __construct(private StockService $stock, private OrderService $orders, private ContextStore $contexts) {}

    /** Executa $callback no contexto (de sistema) da organização. */
    public function as(string $organizationId, string $source, callable $callback): mixed
    {
        $organization = Organization::findOrFail($organizationId);

        return $this->contexts->run(ExecutionContext::forSystem($organization, $source), $callback);
    }

    public function publish(Listing $listing): void
    {
        $listing->loadMissing('connection', 'variants.variant');
        $available = $this->stock->availability($listing->variants->pluck('variant'));
        $variants = $listing->variants->mapWithKeys(fn (ListingVariant $lv) => [$lv->variant_id => [
            'sku' => $lv->variant->sku, 'options' => $lv->variant->options, 'quantity' => self::quantityFor($listing->connection, $available[$lv->variant_id] ?? 0), 'price_cents' => $listing->price_cents,
        ]])->all();

        try {
            $result = Channels::connector($listing->connection->channel)->publish($listing->connection, $listing, $variants);
        } catch (ChannelError $e) {
            $listing->update(['status' => 'error', 'last_error' => $e->getMessage()]);
            Audit::record('commerce.listing.publish_failed', 'failed', $listing, ['error' => mb_substr($e->getMessage(), 0, 300)]);

            return;
        }

        foreach ($listing->variants as $lv) {
            $lv->update(['external_variation_id' => $result['variations'][$lv->variant_id] ?? null, 'pushed_quantity' => $variants[$lv->variant_id]['quantity']]);
        }
        $listing->update(['external_id' => $result['external_id'], 'status' => 'active', 'last_error' => null, 'synced_at' => now()]);
        Audit::record('commerce.listing.published', subject: $listing, metadata: ['external_id' => $result['external_id']]);
    }

    public function update(Listing $listing): void
    {
        $this->attempt($listing, fn ($connector) => $connector->update($listing->connection, $listing));
    }

    public function pause(Listing $listing, bool $paused): void
    {
        if ($this->attempt($listing, fn ($connector) => $connector->pause($listing->connection, $listing, $paused))) {
            $listing->update(['status' => $paused ? 'paused' : 'active']);
        }
    }

    /** Manda ao canal o disponível de cada variação do anúncio, só o que mudou desde o último envio. */
    public function pushStock(Listing $listing): void
    {
        if ($listing->status !== 'active' || $listing->isFull()) {
            return;
        }

        $listing->loadMissing('connection', 'variants.variant');
        $available = $this->stock->availability($listing->variants->pluck('variant'));
        $changed = [];
        foreach ($listing->variants as $lv) {
            $quantity = self::quantityFor($listing->connection, $available[$lv->variant_id] ?? 0);
            if ($lv->pushed_quantity !== $quantity) {
                $changed[$lv->id] = [$lv->external_variation_id ?? $listing->external_id, $quantity];
            }
        }
        if ($changed === []) {
            return;
        }

        $sent = $this->attempt($listing, fn ($connector) => $connector->pushStock($listing->connection, $listing, collect($changed)->mapWithKeys(fn ($c) => [$c[0] => $c[1]])->all()));
        if ($sent) {
            foreach ($changed as $id => [, $quantity]) {
                ListingVariant::whereKey($id)->update(['pushed_quantity' => $quantity]);
            }
            $listing->update(['synced_at' => now()]);
        }
    }

    /**
     * Quanto mostrar no canal: o disponível menos a margem de segurança da conta, até o máximo da conta
     * (settings.stock_buffer / settings.stock_max). Nunca negativo.
     */
    public static function quantityFor(ChannelConnection $connection, int $available): int
    {
        $settings = $connection->settings ?? [];
        $quantity = $available - max(0, (int) ($settings['stock_buffer'] ?? 0));
        if (isset($settings['stock_max']) && $settings['stock_max'] !== null && $settings['stock_max'] !== '') {
            $quantity = min($quantity, max(0, (int) $settings['stock_max']));
        }

        return max(0, $quantity);
    }

    /**
     * Preço sugerido no canal a partir do preço da loja: + acréscimo % e + valor fixo da conta
     * (settings.price_markup_percent / settings.price_add_cents), para cobrir a taxa de cada marketplace.
     */
    public static function priceFor(ChannelConnection $connection, int $baseCents): int
    {
        $settings = $connection->settings ?? [];
        $price = (int) round($baseCents * (1 + max(0, (float) ($settings['price_markup_percent'] ?? 0)) / 100)) + max(0, (int) ($settings['price_add_cents'] ?? 0));

        return max(1, $price);
    }

    /**
     * Traz um pedido do canal para a fila do Foxy (idempotente pelo id no canal). Pedido cancelado no canal
     * cancela aqui e devolve o estoque.
     */
    public function importOrder(ChannelConnection $connection, string $resource): ?Order
    {
        $external = Channels::connector($connection->channel)->fetchOrder($connection, $resource);
        $existing = Order::where('channel', $connection->channel)->where('external_id', $external->externalId)->first();

        if ($existing) {
            if ($external->status === 'canceled' && $existing->status !== 'canceled') {
                $this->orders->cancel($existing, 'cancelado no '.$connection->label());

                return $existing;
            }
            $this->mirrorShipping($existing, $external, $connection);

            return $existing;
        }
        if ($external->status !== 'paid') {
            return null; // Só entra quando o canal confirma o pagamento.
        }

        $items = [];
        foreach ($external->items as $item) {
            $variant = $this->linkedVariant($connection, $item) ?? Variant::where('sku', Str::upper($item['sku']))->first()
                ?? throw new ChannelError("O pedido {$external->externalId} do {$connection->label()} tem o SKU {$item['sku']}, que não existe no Foxy. Cadastre o SKU (ou corrija no anúncio) e o pedido entra na próxima conferência.");
            $items[] = ['variant' => $variant, 'quantity' => $item['quantity'], 'unit_price_cents' => $item['unit_price_cents']];
        }

        $customerId = null;
        if ($external->buyerName) {
            $customerId = ($external->buyerEmail ? Customer::where('email', $external->buyerEmail)->value('id') : null)
                ?? ($external->buyerDocument ? Customer::where('document', $external->buyerDocument)->value('id') : null)
                ?? Customer::create(['name' => $external->buyerName, 'email' => $external->buyerEmail, 'city' => $external->city ?? ($external->address['city'] ?? null),
                    'state' => $external->state ?? ($external->address['state'] ?? null), 'document' => $external->buyerDocument, 'phone' => $external->address['phone'] ?? null])->id;
        }

        $order = $this->orders->place([
            'channel' => $connection->channel,
            'external_id' => $external->externalId,
            'customer_id' => $customerId,
            'items' => $items,
            'paid' => true,
            'payment_method' => 'marketplace',
            'fee_cents' => $external->feeCents,
            'shipping_cents' => $external->shippingCents,
            'placed_at' => $external->placedAt,
            'connection_id' => $connection->id,
            'shipping_method' => $external->shippingMethod,
            'ship_by' => $external->shipBy,
            'shipping_address' => $external->address,
            'external_shipment_id' => $external->shipmentId,
            'external_pack_id' => $external->packId,
        ]);
        $this->mirrorShipping($order, $external, $connection);
        $this->payoutReceivable($connection, $order);

        return $order;
    }

    /**
     * Repasse do canal como conta a receber (opção da conta): total − taxa, vencendo nos dias combinados após a venda.
     * Cancelar o pedido cancela o repasse (OrderService::cancel). Uma vez por pedido.
     */
    private function payoutReceivable(ChannelConnection $connection, Order $order): void
    {
        $settings = $connection->settings ?? [];
        $net = (int) $order->total_cents - (int) $order->fee_cents;
        if (empty($settings['payout_receivables']) || $net <= 0 || Receivable::where('order_id', $order->id)->exists()) {
            return;
        }
        app(FinanceService::class)->installments(
            ['description' => 'Repasse '.$connection->label().' · pedido #'.$order->number.($order->external_id ? ' ('.$order->external_id.')' : ''), 'without_customer' => true],
            $net, 1, ($order->placed_at ?? now())->copy()->addDays((int) ($settings['payout_days'] ?? 30)), $order,
        );
    }

    /**
     * O canal manda no envio dos pedidos dele: enviado lá = enviado aqui (com o rastreio), entregue = concluído.
     * Também completa prazo, envio e endereço que chegaram depois.
     */
    private function mirrorShipping(Order $order, ExternalOrder $external, ChannelConnection $connection): void
    {
        $fill = array_filter([
            'external_shipment_id' => $order->external_shipment_id ? null : $external->shipmentId,
            'ship_by' => $external->shipBy && ! $order->ship_by?->equalTo($external->shipBy) ? $external->shipBy : null,
            'shipping_method' => $order->shipping_method || $external->shippingMethod === 'full' ? null : $external->shippingMethod,
            'shipping_address' => $order->shipping_address ? null : ($external->address ?: null),
            'connection_id' => $order->connection_id ? null : $connection->id,
        ]);
        if ($fill) {
            $order->update($fill);
        }

        if (in_array($external->shippingStatus, ['shipped', 'delivered'], true) && in_array($order->status, ['paid', 'in_fulfillment'], true)) {
            $this->orders->advance($order, 'shipped', $external->trackingCode);
        } elseif ($external->trackingCode && ! $order->tracking_code && $order->status !== 'canceled') {
            $order->update(['tracking_code' => $external->trackingCode]);
        }
        if ($external->shippingStatus === 'delivered' && $order->status === 'shipped') {
            $this->orders->advance($order, 'completed');
        }
    }

    /** Variante pelo anúncio ligado no Foxy (id do anúncio e da variação no canal), quando o conector informa. */
    private function linkedVariant(ChannelConnection $connection, array $item): ?Variant
    {
        if (blank($item['listing_id'] ?? null)) {
            return null;
        }

        return ListingVariant::with('variant')
            ->whereHas('listing', fn ($q) => $q->where('connection_id', $connection->id)->where('external_id', (string) $item['listing_id']))
            ->when(filled($item['variation_id'] ?? null), fn ($q) => $q->where('external_variation_id', (string) $item['variation_id']))
            ->first()?->variant;
    }

    /** Processa um aviso da caixa de entrada. Erro: guarda e tenta de novo na conferência. */
    public function processInbox(InboxItem $item): void
    {
        $connection = ChannelConnection::withoutGlobalScopes()->where('channel', $item->channel)->where('external_account_id', (string) $item->external_account_id)->first();
        if (! $connection || $connection->status === 'disconnected') {
            $item->update(['processed_at' => now(), 'last_error' => 'Conta não conectada a nenhuma loja.']);

            return;
        }

        try {
            $this->as($connection->organization_id, 'canal', function () use ($connection, $item) {
                $fresh = ChannelConnection::findOrFail($connection->id);
                if (str_contains($item->topic, 'question')) {
                    $connector = Channels::connector($fresh->channel);
                    if ($connector instanceof AnswersQuestions) {
                        $this->storeQuestion($fresh, $connector->fetchQuestion($fresh, $item->resource));
                    }
                } elseif (str_contains($item->topic, 'order') || str_contains($item->topic, 'shipment')) {
                    $this->importOrder($fresh, $item->resource);
                }
            });
            $item->update(['processed_at' => now(), 'attempts' => $item->attempts + 1, 'last_error' => null]);
        } catch (Throwable $e) {
            $item->update(['attempts' => $item->attempts + 1, 'last_error' => mb_substr($e->getMessage(), 0, 2000)]);
            if ($e instanceof ChannelError) {
                $connection->attention($e->getMessage());
            } else {
                report($e);
            }
        }
    }

    /** Conferência periódica: renova o token e busca pedidos que algum aviso possa ter perdido. */
    public function reconcile(ChannelConnection $connection): void
    {
        $connector = Channels::connector($connection->channel);

        try {
            if ($connection->token_expires_at && $connection->token_expires_at->lt(now()->addMinutes(30))) {
                $connector->refresh($connection);
            }
            $since = ($connection->last_synced_at ?? now()->subDays(2))->copy()->subHour();
            foreach ($connector->recentOrders($connection, $since) as $resource) {
                $this->importOrder($connection, $resource);
            }
            $this->importInvoices($connection);
            rescue(fn () => $this->syncQuestions($connection), 0);
            rescue(fn () => $this->checkStock($connection), 0); // conferir saldo nunca atrapalha a busca de pedidos
            $connection->update(['last_synced_at' => now(), 'status' => 'active', 'last_error' => null]);
        } catch (ChannelError $e) {
            $connection->attention($e->getMessage());
        }
    }

    /**
     * Conferência do saldo no ar: lê no canal os anúncios há mais tempo sem conferir e, onde o canal mostra
     * outro número (venda por fora, edição manual lá, aviso perdido), manda de novo o saldo do Foxy.
     * No Full só lê (é o estoque do armazém do canal). Devolve quantas variações foram corrigidas.
     */
    public function checkStock(ChannelConnection $connection, int $limit = 30): int
    {
        $connector = Channels::connector($connection->channel);
        if (! $connector instanceof ImportsListings) {
            return 0;
        }

        $fixed = 0;
        $listings = Listing::with('variants.variant', 'connection')->where('connection_id', $connection->id)->where('status', 'active')->whereNotNull('external_id')
            ->orderByRaw('case when synced_at is null then 0 else 1 end')->orderBy('synced_at')->limit($limit)->get();
        foreach ($listings as $listing) {
            try {
                $live = $connector->channelStock($connection, $listing);
            } catch (ChannelError $e) {
                $listing->update(['last_error' => $e->getMessage()]);

                continue;
            }
            $available = $listing->isFull() ? [] : $this->stock->availability($listing->variants->pluck('variant'));
            foreach ($listing->variants as $lv) {
                $key = $lv->external_variation_id ?? $listing->external_id;
                if (! array_key_exists($key, $live)) {
                    continue;
                }
                $changes = ['channel_quantity' => (int) $live[$key]];
                if (! $listing->isFull() && (int) $live[$key] !== self::quantityFor($connection, $available[$lv->variant_id] ?? 0)) {
                    $changes['pushed_quantity'] = (int) $live[$key]; // o próximo envio manda o certo
                    $fixed++;
                }
                $lv->update($changes);
            }
            $listing->update(['synced_at' => now()]);
            $this->pushStock($listing->fresh(['variants.variant', 'connection']));
        }

        if ($fixed > 0) {
            Audit::record('commerce.channel.stock_fixed', subject: $connection, metadata: ['variations' => $fixed]);
        }
        $connection->update(['settings' => array_merge($connection->settings ?? [], ['stock_check' => ['at' => now()->toIso8601String(), 'fixed' => $fixed]])]);

        return $fixed;
    }

    /** Busca no canal as notas dos pedidos vendidos nos últimos 30 dias que ainda estão sem nota. */
    public function importInvoices(ChannelConnection $connection): int
    {
        $connector = Channels::connector($connection->channel);
        if (! $connector instanceof ProvidesInvoices) {
            return 0;
        }

        $found = 0;
        $orders = Order::sold()->where('channel', $connection->channel)->whereNotNull('external_id')
            ->where('placed_at', '>=', now()->subDays(30))
            ->whereDoesntHave('invoices')->limit(50)->get();
        foreach ($orders as $order) {
            $invoice = $connector->fetchInvoice($connection, $order->external_id);
            if ($invoice && NfeXml::validKey($invoice['access_key'] ?? '')) {
                FiscalDocument::firstOrCreate(['access_key' => $invoice['access_key']], [
                    'order_id' => $order->id, 'source' => $connection->channel, 'number' => $invoice['number'] ?? null,
                    'series' => $invoice['series'] ?? null, 'issued_at' => $invoice['issued_at'] ?? null, 'total_cents' => $invoice['total_cents'] ?? null,
                ]);
                $found++;
            }
        }

        return $found;
    }

    /** Guarda (ou atualiza) uma pergunta vinda do canal, ligada ao anúncio do Foxy quando houver. */
    public function storeQuestion(ChannelConnection $connection, array $data): ChannelQuestion
    {
        $question = ChannelQuestion::firstOrNew(['connection_id' => $connection->id, 'external_id' => (string) $data['id']]);
        $itemId = isset($data['item_id']) ? (string) $data['item_id'] : null;
        $question->fill([
            'external_item_id' => $itemId,
            'listing_id' => $itemId ? Listing::where('connection_id', $connection->id)->where('external_id', $itemId)->value('id') : null,
            'text' => mb_substr((string) ($data['text'] ?? ''), 0, 5000),
            'asked_at' => $data['asked_at'] ?? $question->asked_at ?? now(),
        ]);
        $status = in_array($data['status'] ?? 'open', ['open', 'answered', 'closed'], true) ? $data['status'] : 'open';
        // Resposta dada aqui e ainda não refletida lá não volta a "sem resposta".
        if (! ($question->status === 'answered' && $status === 'open')) {
            $question->status = $status;
        }
        if (filled($data['answer'] ?? null) && blank($question->answer)) {
            $question->answer = (string) $data['answer'];
            $question->answered_at ??= now();
        }
        $question->save();

        return $question;
    }

    /** Traz as perguntas sem resposta (complementa os avisos que se perderam). */
    public function syncQuestions(ChannelConnection $connection): int
    {
        $connector = Channels::connector($connection->channel);
        if (! $connector instanceof AnswersQuestions) {
            return 0;
        }
        $open = $connector->openQuestions($connection);
        foreach ($open as $data) {
            $this->storeQuestion($connection, $data);
        }

        return count($open);
    }

    /** Responde no canal; erro do canal fica na pergunta e volta como ChannelError. */
    public function answer(ChannelQuestion $question, string $text, ?int $userId): void
    {
        $question->loadMissing('connection');
        $connector = Channels::connector($question->connection->channel);
        if (! $connector instanceof AnswersQuestions) {
            throw new ChannelError('Este canal não recebe respostas pelo Foxy.');
        }

        try {
            $connector->answerQuestion($question->connection, $question->external_id, $text);
        } catch (ChannelError $e) {
            $question->update(['error' => $e->getMessage()]);

            throw $e;
        }
        $question->update(['answer' => $text, 'status' => 'answered', 'answered_at' => now(), 'answered_by' => $userId, 'error' => null]);
        Audit::record('commerce.channel.question_answered', subject: $question);
    }

    /** Chama o canal; em erro, marca o anúncio e devolve false. */
    private function attempt(Listing $listing, callable $call): bool
    {
        $listing->loadMissing('connection');

        try {
            $call(Channels::connector($listing->connection->channel));

            return true;
        } catch (ChannelError $e) {
            $listing->update(['last_error' => $e->getMessage()]);

            return false;
        }
    }
}
