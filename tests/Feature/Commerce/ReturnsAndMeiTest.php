<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\Variant;
use App\Commerce\Finance\Payable;
use App\Commerce\Finance\Receivable;
use App\Commerce\Fulfillment\FulfillmentService;
use App\Commerce\Insights\FinanceReport;
use App\Commerce\Insights\MeiReport;
use App\Commerce\Inventory\StockLevel;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Customer;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderService;
use App\Commerce\Returns\OrderReturn;
use App\Commerce\Returns\OrderReturnNotification;
use App\Commerce\Storefront\Buyer;
use App\Commerce\Stores\OpenStore;
use App\Commerce\Stores\Store;
use App\Models\User;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use App\Platform\Memberships\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Devoluções (estoque e dinheiro juntos), endereço em campos com CPF opcional e receita mensal do MEI. */
class ReturnsAndMeiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Store $store;

    /** @var array<string, Variant> */
    private array $v = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
        Notification::fake();
        $this->owner = User::factory()->create();
        $this->store = app(OpenStore::class)->open($this->owner, 'Moda da Ana', '11988887777');
        $this->inStore(function () {
            $catalog = app(CatalogService::class);
            $catalog->create(['name' => 'Camiseta', 'price_cents' => 8000, 'cost_cents' => 3000, 'sku' => 'CAM'], [], []);
            $catalog->create(['name' => 'Boné', 'price_cents' => 5000, 'cost_cents' => 2000, 'sku' => 'BONE'], [], []);
            foreach (Variant::all() as $variant) {
                app(StockService::class)->receive($variant, 10);
            }
            $this->v = Variant::all()->keyBy('sku')->all();
        });
        $this->store->forceFill(['published_at' => now(), 'pix_key' => 'ana@loja.test', 'pix_name' => 'Ana', 'pix_city' => 'Campinas',
            'delivery' => ['pickup' => true, 'pickup_address' => 'Rua A, 1', 'local' => true, 'local_fee_cents' => 1200, 'shipping' => true, 'shipping_fee_cents' => 2500]])->save();
    }

    private function url(string $path): string
    {
        return 'http://'.config('foxy.hosts.commerce').$path;
    }

    private function inStore(callable $callback): mixed
    {
        return app(ContextStore::class)->run(ExecutionContext::forUser($this->store->organization, $this->owner->id), $callback);
    }

    private function onHand(string $sku): int
    {
        return $this->inStore(fn () => StockLevel::where('variant_id', $this->v[$sku]->id)->value('on_hand'));
    }

    /** 2 camisetas + 1 boné = 210,00; desconto 21,00; entrega 12,00; total 201,00. */
    private function order(array $extra = []): Order
    {
        return $this->inStore(fn () => app(OrderService::class)->place($extra + [
            'channel' => 'loja', 'paid' => true, 'payment_method' => 'pix', 'discount_cents' => 2100, 'shipping_cents' => 1200, 'shipping_method' => 'local',
            'customer_id' => Customer::create(['name' => 'Bia Lima', 'phone' => '11977776666', 'email' => 'bia@cliente.test'])->id,
            'items' => [['variant' => $this->v['CAM'], 'quantity' => 2], ['variant' => $this->v['BONE'], 'quantity' => 1]],
        ])->load('items'));
    }

    private function fresh(Order $order): Order
    {
        return $this->inStore(fn () => Order::with('items', 'returns')->findOrFail($order->id));
    }

    private function item(Order $order, string $sku): string
    {
        return $order->items->firstWhere('sku', $sku)->id;
    }

    private function giveBack(Order $order, array $quantities, array $data = [], bool $damaged = false)
    {
        $returned = collect($quantities)->mapWithKeys(fn ($q, $sku) => [$this->item($order, $sku) => ['quantity' => $q, 'damaged' => $damaged ? 1 : 0]])->all();

        return $this->actingAs($this->owner)->post($this->url("/app/pedidos/{$order->id}/devolver"), $data + ['kind' => 'arrependimento', 'returned' => $returned]);
    }

    private function buyer(string $action, Order $order, array $data)
    {
        return $this->post(URL::signedRoute("commerce.storefront.order.{$action}", ['slug' => $this->store->slug, 'order' => $order->id]), $data);
    }

    public function test_devolucao_em_partes_acerta_estoque_dinheiro_e_relatorios(): void
    {
        $order = $this->order(['status' => 'completed']);
        $this->inStore(fn () => $order->update(['status' => 'completed', 'completed_at' => now()]));
        $this->actingAs($this->owner)->get($this->url("/app/pedidos/{$order->id}"))->assertOk()->assertSee('Registrar devolução')->assertSee('Quantas voltaram');

        $this->giveBack($order, ['CAM' => 1])->assertSessionHasNoErrors();
        $this->assertSame([9, 9], [$this->onHand('CAM'), $this->onHand('BONE')]);
        $payable = $this->inStore(fn () => Payable::sole());
        $this->assertSame(['devolucao', 7200, 'aberto'], [$payable->category, $payable->amount_cents, $payable->status]); // 80,00 menos 10% de desconto
        $fresh = $this->fresh($order);
        $this->assertSame([7200, 3000, 20100 - 7200], [$fresh->returned_cents, $fresh->returned_cost_cents, $fresh->netCents()]);

        // O restante com a entrega: fecha exatamente no total pago.
        $this->giveBack($order, ['CAM' => 1, 'BONE' => 1], ['shipping' => 1, 'refunded' => 1, 'method' => 'pix'])->assertSessionHasNoErrors();
        $fresh = $this->fresh($order);
        $this->assertSame([20100, 0, 'completed', true], [$fresh->returned_cents, $fresh->netCents(), $fresh->status, $fresh->isFullyReturned()]);
        $this->assertSame([10, 10], [$this->onHand('CAM'), $this->onHand('BONE')]);
        $this->assertSame(['aberto' => 7200, 'pago' => 12900], $this->inStore(fn () => Payable::orderBy('status')->pluck('amount_cents', 'status')->all()));
        $this->inStore(function () {
            $report = new FinanceReport([]);
            $this->assertSame([0, 20100, 0], [$report->kpis()['revenue'], $report->kpis()['returned'], $report->kpis()['cost']]);
        });
        $this->giveBack($order, ['CAM' => 1])->assertSessionHasErrors('return');
        $this->get($this->url('/app/devolucoes'))->assertOk()->assertSee('Falta devolver o dinheiro')->assertSee('Dinheiro devolvido em 10/12/2026');
        $this->get($this->url('/app/devolucoes?exportar=planilha'))->assertOk();
        $this->get($this->url('/app/devolucoes?exportar=pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get($this->url("/app/pedidos/{$order->id}"))->assertOk()->assertSee('devolvido')->assertDontSee('Quantas voltaram');
        $this->get($this->url('/app'))->assertOk()->assertSee('Devoluções');
    }

    public function test_peca_com_defeito_vira_perda_e_desfazer_volta_tudo(): void
    {
        $order = $this->order();
        $this->giveBack($order, ['CAM' => 2], ['kind' => 'defeito'], damaged: true)->assertSessionHasNoErrors();
        $this->assertSame(8, $this->onHand('CAM')); // não volta para a venda
        $fresh = $this->fresh($order);
        $this->assertSame([14400, 0, 'paid'], [$fresh->returned_cents, $fresh->returned_cost_cents, $fresh->status]);

        // Na caixa só vai o que o cliente não devolveu.
        $this->assertSame([['BONE', 1]], $this->inStore(fn () => array_map(fn ($u) => [$u['sku'], $u['quantity']], app(FulfillmentService::class)->units($fresh))));

        $return = $fresh->returns->sole();
        $this->post($this->url("/app/devolucoes/{$return->id}/desfazer"))->assertSessionHasNoErrors();
        $this->assertSame(8, $this->onHand('CAM')); // continua vendida
        $fresh = $this->fresh($order);
        $this->assertSame([0, 0, 2], [$fresh->returned_cents, $fresh->returned_cost_cents, $fresh->items->firstWhere('sku', 'CAM')->remaining()]);
        $this->assertSame('cancelado', $this->inStore(fn () => Payable::sole()->status));
        $this->post($this->url("/app/devolucoes/{$return->id}/desfazer"))->assertSessionHasErrors('return');

        // Depois de desfeita, cancelar o pedido devolve cada peça uma vez só.
        $this->post($this->url("/app/pedidos/{$order->id}/cancelar"))->assertSessionHasNoErrors();
        $this->assertSame([10, 10], [$this->onHand('CAM'), $this->onHand('BONE')]);
    }

    public function test_tudo_devolvido_antes_do_envio_cancela_sem_repor_duas_vezes(): void
    {
        $order = $this->order();
        $this->giveBack($order, ['CAM' => 2, 'BONE' => 1], ['shipping' => 1])->assertSessionHasNoErrors();
        $this->assertSame('canceled', $this->fresh($order)->status);
        $this->assertSame([10, 10], [$this->onHand('CAM'), $this->onHand('BONE')]);
        $this->assertSame([20100, 'aberto'], $this->inStore(fn () => [Payable::sole()->amount_cents, Payable::sole()->status]));
    }

    public function test_kit_devolvido_repoe_cada_peca(): void
    {
        $kit = $this->inStore(fn () => app(CatalogService::class)->createKit(['name' => 'Kit', 'price_cents' => 11000, 'sku' => 'KIT'], [$this->v['BONE']->id => 1, $this->v['CAM']->id => 2])->variants()->sole());
        $order = $this->order(['discount_cents' => 0, 'items' => [['variant' => $kit, 'quantity' => 2]]]);
        $this->assertSame([6, 8], [$this->onHand('CAM'), $this->onHand('BONE')]);
        $this->giveBack($order, ['KIT' => 1])->assertSessionHasNoErrors();
        $this->assertSame([8, 9], [$this->onHand('CAM'), $this->onHand('BONE')]);
    }

    public function test_crediario_abate_parcelas_e_marketplace_nao_cria_conta(): void
    {
        $this->actingAs($this->owner)->post($this->url('/app/pedidos'), ['channel' => 'whatsapp', 'payment_method' => 'crediario', 'installments' => 3, 'first_due' => '2027-01-10',
            'customer' => ['name' => 'Carla', 'phone' => '11955554444'], 'items' => [['sku' => 'CAM', 'quantity' => 3]]])->assertSessionHasNoErrors();
        $order = $this->inStore(fn () => Order::with('items')->sole());
        $this->giveBack($order, ['CAM' => 1])->assertSessionHasNoErrors();
        $this->assertSame(16000, (int) $this->inStore(fn () => Receivable::open()->sum('amount_cents')));
        $this->assertSame(0, $this->inStore(fn () => Payable::count()));
        $this->post($this->url('/app/devolucoes/'.$this->fresh($order)->returns->sole()->id.'/desfazer'))->assertSessionHasNoErrors();
        $this->assertSame(24000, (int) $this->inStore(fn () => Receivable::open()->sum('amount_cents')));

        $market = $this->order(['channel' => 'mercadolivre', 'payment_method' => 'marketplace']);
        $this->giveBack($market, ['BONE' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->inStore(fn () => Payable::count()));
        $this->assertSame('Acertado pelo marketplace', $this->fresh($market)->returns->sole()->moneyLabel());
    }

    public function test_limites_do_valor_da_troca_e_do_pedido_nao_pago(): void
    {
        $order = $this->order();
        $this->giveBack($order, ['CAM' => 3])->assertSessionHasErrors('return');
        $this->giveBack($order, ['CAM' => 0])->assertSessionHasErrors('return');
        $this->giveBack($order, ['CAM' => 1], ['refund' => '999,00'])->assertSessionHasErrors('refund');
        $this->giveBack($order, ['CAM' => 1], ['refund' => 'abc'])->assertSessionHasErrors('refund');
        $this->assertSame([8, 0], [$this->onHand('CAM'), $this->inStore(fn () => OrderReturn::count())]); // nada ficou pela metade
        $this->giveBack($order, ['CAM' => 1], ['refund' => '50,00'])->assertSessionHasNoErrors();
        $this->assertSame(5000, $this->fresh($order)->returned_cents);

        $unpaid = $this->order(['paid' => false]);
        $this->giveBack($unpaid, ['CAM' => 1])->assertSessionHasErrors('return');
    }

    public function test_comprador_pede_pela_pagina_e_a_loja_conclui(): void
    {
        $order = $this->order();
        $page = URL::signedRoute('commerce.storefront.order', ['slug' => $this->store->slug, 'order' => $order->id]);
        $this->get($page)->assertOk()->assertSee('Desistir da compra ou avisar um defeito');
        $this->post($this->url("/{$this->store->slug}/pedido/{$order->id}/devolver"), ['kind' => 'arrependimento'])->assertForbidden(); // sem assinatura
        $this->buyer('return', $order, ['kind' => 'defeito'])->assertSessionHasErrors('reason');

        $this->buyer('return', $order, ['kind' => 'arrependimento', 'pix_key' => 'bia@pix.test'])->assertSessionHasNoErrors();
        $this->buyer('return', $order, ['kind' => 'arrependimento'])->assertSessionHasNoErrors(); // segundo clique
        $return = $this->inStore(fn () => OrderReturn::sole());
        $this->assertNotSame('bia@pix.test', DB::table('commerce_order_returns')->value('pix_key'));
        Notification::assertSentToTimes($this->owner, OrderReturnNotification::class, 1);
        Notification::assertSentTo(new AnonymousNotifiable, OrderReturnNotification::class, fn ($n, $c, $to) => $to->routes['mail'] === 'bia@cliente.test' && str_contains(implode(' ', $n->toMail($to)->introLines), $return->protocol()));
        $this->get($page)->assertSee($return->protocol())->assertDontSee('bia@pix.test')->assertDontSee('Desistir da compra ou avisar um defeito');

        $this->actingAs($this->owner)->get($this->url('/app'))->assertSee('1 cliente pediu devolução');
        $this->get($this->url("/app/pedidos/{$order->id}"))->assertSee('bia@pix.test')->assertSee('Concluir a devolução');
        $this->post($this->url("/app/pedidos/{$order->id}/cancelar"))->assertSessionHasErrors('status'); // senão o dinheiro ficaria sem registro
        $this->giveBack($order, ['CAM' => 2, 'BONE' => 1], ['shipping' => 1, 'reason' => 'Combinado!'])->assertSessionHasNoErrors();
        $this->assertSame(['done', 20100], $this->inStore(fn () => [OrderReturn::sole()->status, OrderReturn::sole()->refund_cents]));
        $this->get($page)->assertOk()->assertSee('Combinado!')->assertSee('R$ 201,00');
    }

    public function test_prazos_do_comprador_e_resposta_da_loja(): void
    {
        $order = $this->order();
        $this->inStore(fn () => $order->update(['status' => 'completed', 'completed_at' => now()]));
        $this->travel(7)->days();
        $this->buyer('return', $order, ['kind' => 'arrependimento'])->assertSessionHasNoErrors();
        $return = $this->inStore(fn () => OrderReturn::sole());
        $this->actingAs($this->owner)->post($this->url("/app/devolucoes/{$return->id}/encerrar"), ['answer' => ''])->assertSessionHasErrors('answer');
        $this->post($this->url("/app/devolucoes/{$return->id}/encerrar"), ['answer' => 'Combinamos pelo WhatsApp.'])->assertSessionHasNoErrors();
        $this->get(URL::signedRoute('commerce.storefront.order', ['slug' => $this->store->slug, 'order' => $order->id]))->assertSee('Combinamos pelo WhatsApp.')->assertSee('Procon');

        $this->travel(1)->days();
        $this->buyer('return', $order, ['kind' => 'arrependimento'])->assertSessionHasErrors('kind');
        $this->buyer('return', $order, ['kind' => 'defeito', 'reason' => 'Descosturou'])->assertSessionHasNoErrors();
        $this->inStore(fn () => OrderReturn::where('status', 'requested')->update(['status' => 'refused']));
        $this->inStore(fn () => Order::whereKey($order->id)->update(['completed_at' => now()->subDays(91)]));
        $this->buyer('return', $order, ['kind' => 'defeito', 'reason' => 'Descosturou'])->assertSessionHasErrors('kind');
    }

    public function test_comprador_cancela_antes_de_pagar_mas_nao_depois(): void
    {
        $order = $this->order(['paid' => false]);
        $this->buyer('cancel', $order, [])->assertSessionHasErrors('unpaid');
        $this->buyer('cancel', $order, ['unpaid' => 1])->assertSessionHasNoErrors();
        $this->assertSame('canceled', $this->fresh($order)->status);
        $this->assertSame(0, $this->inStore(fn () => (int) StockLevel::sum('reserved')));
        $this->get(URL::signedRoute('commerce.storefront.order', ['slug' => $this->store->slug, 'order' => $order->id]))->assertOk()->assertSee('Não faça o Pix deste pedido');

        $paid = $this->order();
        $this->buyer('cancel', $paid, ['unpaid' => 1]);
        $this->assertSame('paid', $this->fresh($paid)->status);
    }

    public function test_so_dono_ou_gerente_e_so_da_propria_loja(): void
    {
        $order = $this->order();
        $attendant = User::factory()->create();
        Membership::create(['organization_id' => $this->store->organization_id, 'user_id' => $attendant->id, 'role' => 'attendant']);
        $body = ['kind' => 'outro', 'returned' => [$this->item($order, 'CAM') => ['quantity' => 1]]];
        $this->actingAs($attendant)->post($this->url("/app/pedidos/{$order->id}/devolver"), $body)->assertForbidden();
        $this->giveBack($order, ['CAM' => 1])->assertSessionHasNoErrors();
        $return = $this->fresh($order)->returns->sole();

        $other = User::factory()->create();
        app(OpenStore::class)->open($other, 'Loja da Bia');
        $this->actingAs($other)->post($this->url("/app/pedidos/{$order->id}/devolver"), $body)->assertNotFound();
        $this->post($this->url("/app/devolucoes/{$return->id}/desfazer"))->assertNotFound();
        $this->get($this->url('/app/devolucoes'))->assertOk()->assertDontSee('Bia Lima');
    }

    public function test_cpf_e_cnpj_sao_conferidos(): void
    {
        foreach (['529.982.247-25', '11.222.333/0001-81', '12.ABC.345/01DE-35'] as $valid) {
            $this->assertTrue(Buyer::validDocument($valid), $valid);
        }
        foreach (['529.982.247-24', '111.111.111-11', '11.222.333/0001-80', '12.ABC.345/01DE-36', '123', '00000000000000'] as $invalid) {
            $this->assertFalse(Buyer::validDocument($invalid), $invalid);
        }
    }

    public function test_compra_pede_endereco_em_campos_e_cpf_so_se_quiser(): void
    {
        $slug = $this->store->slug;
        $this->post($this->url("/{$slug}/carrinho"), ['variant_id' => $this->v['CAM']->id, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->get($this->url("/{$slug}/finalizar"))->assertOk()->assertSee('CPF ou CNPJ (opcional)');
        $buyer = ['name' => 'Bia Lima', 'phone' => '11977776666'];
        $address = ['street' => 'Rua B', 'number' => '2', 'complement' => 'Ap 3', 'district' => 'Centro', 'city' => 'Campinas', 'state' => 'SP'];
        $this->post($this->url("/{$slug}/finalizar"), $buyer + ['delivery' => 'local'])->assertSessionHasErrors(['street', 'number', 'district', 'city', 'state'])->assertSessionDoesntHaveErrors('zip');
        $this->post($this->url("/{$slug}/finalizar"), $buyer + $address + ['delivery' => 'shipping'])->assertSessionHasErrors('zip');
        $this->post($this->url("/{$slug}/finalizar"), $buyer + $address + ['delivery' => 'local', 'document' => '111'])->assertSessionHasErrors('document');
        $this->post($this->url("/{$slug}/finalizar"), $buyer + $address + ['delivery' => 'shipping', 'zip' => '13000-000', 'document' => '529.982.247-25'])->assertSessionHasNoErrors();

        $order = $this->inStore(fn () => Order::with('customer')->sole());
        $this->assertSame('52998224725', $order->customer->document);
        $this->assertSame(['Rua B', '2', 'Ap 3', 'Centro', 'Campinas', 'SP', '13000000'], array_map(fn ($k) => $order->shipping_address[$k], ['street', 'number', 'complement', 'district', 'city', 'state', 'zip']));
        $this->assertArrayNotHasKey('document', session('commerce_buyer'));

        $this->actingAs($this->owner)->post($this->url("/app/pedidos/{$order->id}/editar"), ['ship' => ['number' => '20', 'intruso' => 'x']])->assertSessionHasNoErrors();
        $saved = $this->fresh($order)->shipping_address;
        $this->assertSame(['20', 'Rua B'], [$saved['number'], $saved['street']]);
        $this->assertArrayNotHasKey('intruso', $saved);

        // Retirada não pede endereço.
        auth()->logout();
        $this->post($this->url("/{$slug}/carrinho"), ['variant_id' => $this->v['BONE']->id, 'quantity' => 1]);
        $this->post($this->url("/{$slug}/finalizar"), $buyer + ['delivery' => 'pickup'])->assertSessionHasNoErrors();
    }

    public function test_receita_do_mei_mes_a_mes_com_devolucao_no_mes_dela(): void
    {
        $november = $this->order(['placed_at' => now()->setDate(2026, 11, 20), 'discount_cents' => 0]); // 222,00
        $this->inStore(fn () => $november->update(['status' => 'completed', 'completed_at' => now()]));
        $december = $this->order(['discount_cents' => 0]);
        $this->inStore(fn () => $december->fiscalDocuments()->create(['source' => 'manual', 'status' => 'authorized', 'access_key' => str_repeat('1', 44), 'total_cents' => 22200]));
        $this->order(['paid' => false]);
        $this->giveBack($november, ['BONE' => 1])->assertSessionHasNoErrors();

        $rows = $this->inStore(fn () => app(MeiReport::class)->year(2026));
        $this->assertSame([22200, 0, 22200], [$rows[10]['without'], $rows[10]['with'], $rows[10]['total']]);
        $this->assertSame([0, 22200, 5000, 5000], [$rows[11]['without'], $rows[11]['with'], $rows[11]['returns'], $rows[11]['excess']]);
        $form = MeiReport::form($rows[10], 'comercio');
        $this->assertSame([10, 22200, 22200], [count($form), $form[0][1], $form[9][1]]);

        $this->assertSame([8100000, 11000000, 14000000, 14000000, 916667 * 3], [MeiReport::limit(2026), MeiReport::limit(2027), MeiReport::limit(2028), MeiReport::limit(2031), MeiReport::limit(2027, 10)]);
        $this->actingAs($this->owner)->get($this->url('/app/relatorios?aba=mei'))->assertOk()->assertSee('R$ 81.000,00')->assertSee('Baixar PDF')->assertSee('exportar=pdf', false);
        $this->get($this->url('/app/relatorios?aba=mei&ano=2026&mes=11&exportar=pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get($this->url('/app/relatorios?aba=mei&exportar=planilha'))->assertOk();
    }
}
