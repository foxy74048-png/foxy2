<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\Variant;
use App\Commerce\Channels\ChannelConnection;
use App\Commerce\Channels\Channels;
use App\Commerce\Channels\FakeConnector;
use App\Commerce\Inventory\StockLevel;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderService;
use App\Commerce\Stores\OpenStore;
use App\Commerce\Stores\Store;
use App\Models\User;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use App\Platform\Memberships\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Expedição (docs/09, seção 12): fila por etapa e forma de envio, prazo, lista de separação somada (kit vira
 * peças), conferência pelo leitor, etiquetas (do canal e do Foxy) e despacho em lote. Full fora da expedição.
 */
class FulfillmentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Store $store;

    /** @var array<string, Variant> */
    private array $v = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->store = app(OpenStore::class)->open($this->owner, 'Moda da Ana');

        $this->inStore(function () {
            $catalog = app(CatalogService::class);
            $catalog->create(['name' => 'Camiseta', 'price_cents' => 8000, 'cost_cents' => 3000, 'sku' => 'CAM'], ['Tamanho'], [['P', 'M']]);
            $catalog->create(['name' => 'Boné', 'price_cents' => 5000, 'sku' => 'BONE'], [], []);
            foreach (Variant::all() as $variant) {
                app(StockService::class)->receive($variant, 20);
            }
            Variant::where('sku', 'BONE')->update(['gtin' => '7891234567895']);
            $catalog->createKit(['name' => 'Kit Verão', 'price_cents' => 11990, 'sku' => 'KIT'], [Variant::where('sku', 'CAM-M')->value('id') => 2, Variant::where('sku', 'BONE')->value('id') => 1]);
            $this->v = Variant::all()->keyBy('sku')->all();
        });
    }

    protected function tearDown(): void
    {
        Channels::fake(null);
        parent::tearDown();
    }

    private function url(string $path): string
    {
        return 'http://'.config('foxy.hosts.commerce').$path;
    }

    private function inStore(callable $callback): mixed
    {
        return app(ContextStore::class)->run(ExecutionContext::forUser($this->store->organization, $this->owner->id), $callback);
    }

    private function place(array $items, array $extra = []): Order
    {
        return $this->inStore(fn () => app(OrderService::class)->place($extra + [
            'channel' => 'whatsapp', 'paid' => true, 'customer' => ['name' => 'Bia', 'phone' => '11999990000'],
            'items' => collect($items)->map(fn ($q, $sku) => ['variant' => $this->v[$sku], 'quantity' => $q])->values()->all(),
        ]));
    }

    private function fresh(Order $order): Order
    {
        return $this->inStore(fn () => Order::findOrFail($order->id));
    }

    public function test_fila_por_etapa_forma_de_envio_e_prazo_vencido(): void
    {
        $late = $this->place(['CAM-P' => 1], ['shipping_method' => 'coleta', 'ship_by' => now()->subHour()]);
        $this->place(['BONE' => 1], ['shipping_method' => 'correios', 'ship_by' => now()->addDays(2)]);
        $this->place(['BONE' => 1], ['shipping_method' => 'full', 'channel' => 'mercadolivre']);
        $this->place(['BONE' => 1], ['paid' => false]); // aguardando pagamento: ainda não é expedição

        $this->actingAs($this->owner)->get($this->url('/app/expedicao'))->assertOk()
            ->assertSee('1 pedido(s) com o prazo de despacho vencido')->assertSee('Atrasado')
            ->assertSee('#'.$late->number)->assertSee('Coleta do marketplace')->assertSee('Correios')
            ->assertDontSee('Full (armazém do marketplace)</td>', false);

        $this->get($this->url('/app/expedicao?envio=correios'))->assertOk()->assertDontSee('#'.$late->number.'</strong>', false);
        $this->get($this->url('/app/expedicao?exportar=planilha'))->assertOk();
    }

    public function test_separar_em_lote_e_lista_soma_as_pecas_com_kit_aberto(): void
    {
        $a = $this->place(['CAM-M' => 1, 'KIT' => 1]);
        $b = $this->place(['CAM-M' => 2, 'BONE' => 1]);

        $this->actingAs($this->owner)->post($this->url('/app/expedicao/separar'), ['ids' => [$a->id, $b->id]])
            ->assertRedirectContains('/app/expedicao/lista')->assertSessionHas('status', '2 pedido(s) passaram para "Separando".');
        $this->assertSame('in_fulfillment', $this->fresh($a)->status);
        $this->assertNotNull($this->fresh($a)->picked_at);

        $lines = $this->inStore(fn () => app(\App\Commerce\Fulfillment\FulfillmentService::class)->pickingList(Order::whereIn('id', [$a->id, $b->id])->get()))->keyBy('sku');
        $this->assertSame(5, $lines['CAM-M']['quantity']); // 1 + 2 do kit + 2
        $this->assertSame(2, $lines['BONE']['quantity']);   // 1 do kit + 1
        $this->assertFalse($lines->has('KIT'));
        $this->assertSame([$a->number, $b->number], $lines['CAM-M']['orders']);

        $this->get($this->url('/app/expedicao/lista?ids[]='.$a->id.'&ids[]='.$b->id))->assertOk()->assertSee('Lista de separação')->assertSee('7891234567895');
    }

    public function test_conferencia_pelo_leitor_aceita_sku_ou_codigo_de_barras_e_aponta_o_que_falta(): void
    {
        $order = $this->place(['CAM-P' => 2, 'BONE' => 1]);

        $this->actingAs($this->owner)->get($this->url("/app/expedicao/{$order->id}/conferir"))->assertOk()->assertSee('Passe o leitor');

        $this->post($this->url("/app/expedicao/{$order->id}/conferir"), ['codes' => ['cam-p', '7891234567895', 'CAM-M']])
            ->assertSessionHasErrors(['codes' => 'Não são deste pedido: CAM-M. Camiseta — P (CAM-P): lidas 1 de 2.']);
        $this->assertNull($this->fresh($order)->checked_at);

        $this->post($this->url("/app/expedicao/{$order->id}/conferir"), ['codes' => ['CAM-P', 'cam-p', '7891234567895']])
            ->assertRedirect($this->url('/app/expedicao?etapa=despachar'));
        $fresh = $this->fresh($order);
        $this->assertSame('in_fulfillment', $fresh->status);
        $this->assertNotNull($fresh->checked_at);
        $this->assertSame('despachar', $fresh->fulfillmentStage());
    }

    public function test_conferir_sem_leitor_e_vai_para_o_proximo_da_fila(): void
    {
        $first = $this->place(['BONE' => 1]);
        $second = $this->place(['CAM-P' => 1]);
        $this->inStore(fn () => app(\App\Commerce\Fulfillment\FulfillmentService::class)->startPicking(Order::whereIn('id', [$first->id, $second->id])->get()));

        $this->actingAs($this->owner)->post($this->url("/app/expedicao/{$first->id}/conferir"), ['sem_leitor' => '1'])
            ->assertRedirect($this->url("/app/expedicao/{$second->id}/conferir"));
        $this->assertNotNull($this->fresh($first)->checked_at);
    }

    public function test_despachar_em_lote_com_rastreio(): void
    {
        $a = $this->place(['BONE' => 1]);
        $b = $this->place(['CAM-P' => 1]);

        $this->actingAs($this->owner)->post($this->url('/app/expedicao/despachar'), ['ids' => [$a->id, $b->id], 'tracking' => [$a->id => 'BR123', $b->id => '']])
            ->assertSessionHas('status', '2 pedido(s) marcados como enviados.');
        $this->assertSame('shipped', $this->fresh($a)->status);
        $this->assertSame('BR123', $this->fresh($a)->tracking_code);
        $this->assertNull($this->fresh($b)->tracking_code);

        $this->post($this->url('/app/expedicao/despachar'), [])->assertSessionHasErrors('ids');
    }

    public function test_etiquetas_do_canal_num_arquivo_e_do_foxy_para_os_outros(): void
    {
        Channels::fake($market = new FakeConnector);
        $connection = $this->inStore(fn () => ChannelConnection::create(['channel' => 'mercadolivre', 'external_account_id' => '99', 'name' => 'LOJA_ANA', 'access_token' => 't']));
        $ml = $this->place(['BONE' => 1], ['channel' => 'mercadolivre', 'external_id' => 'ML-1', 'external_shipment_id' => 'ENV-1', 'connection_id' => $connection->id, 'shipping_method' => 'coleta']);
        $own = $this->place(['CAM-P' => 1], ['shipping_method' => 'correios', 'shipping_address' => ['name' => 'Bia Souza', 'text' => 'Rua das Flores, 10 — Centro', 'city' => 'Campinas']]);

        $this->actingAs($this->owner)->get($this->url('/app/expedicao/etiquetas?ids[]='.$ml->id.'&ids[]='.$own->id))->assertOk()
            ->assertSee('Baixar etiquetas do Mercado Livre')->assertSee('Bia Souza')->assertSee('Rua das Flores, 10 — Centro')->assertSee('Pedido #'.$own->number);

        $file = $this->get($this->url("/app/expedicao/etiquetas/canal/{$connection->id}?ids[]={$ml->id}&ids[]={$own->id}"))->assertOk();
        $this->assertSame('application/pdf', $file->headers->get('Content-Type'));
        $this->assertSame([['ENV-1']], $market->labelRequests);
    }

    public function test_pedido_full_nao_mexe_no_estoque_da_loja_nem_ao_cancelar(): void
    {
        $before = $this->inStore(fn () => StockLevel::where('variant_id', $this->v['BONE']->id)->value('on_hand'));
        $order = $this->place(['BONE' => 3], ['channel' => 'mercadolivre', 'shipping_method' => 'full']);
        $this->assertSame($before, $this->inStore(fn () => StockLevel::where('variant_id', $this->v['BONE']->id)->value('on_hand')));

        $this->inStore(fn () => app(OrderService::class)->cancel(Order::findOrFail($order->id)));
        $this->assertSame($before, $this->inStore(fn () => StockLevel::where('variant_id', $this->v['BONE']->id)->value('on_hand')));
    }

    public function test_pedido_manual_e_loja_propria_guardam_forma_de_envio_e_endereco(): void
    {
        $this->actingAs($this->owner)->post($this->url('/app/pedidos'), [
            'channel' => 'whatsapp', 'customer' => ['name' => 'Carla'], 'items' => [['sku' => 'BONE', 'quantity' => 1]], 'paid' => '1',
            'shipping_method' => 'local', 'address' => 'Av. Brasil, 500, Jardim, Campinas/SP',
        ])->assertSessionHasNoErrors();
        $order = $this->inStore(fn () => Order::latest('number')->first());
        $this->assertSame('local', $order->shipping_method);
        $this->assertSame(['Av. Brasil, 500, Jardim, Campinas/SP'], $order->addressLines());

        // "full" não se escolhe na mão.
        $this->post($this->url('/app/pedidos'), ['channel' => 'whatsapp', 'items' => [['sku' => 'BONE']], 'shipping_method' => 'full'])->assertSessionHasErrors('shipping_method');

        $this->post($this->url("/app/pedidos/{$order->id}/editar"), ['shipping_method' => 'correios', 'address' => 'Rua Nova, 1'])->assertSessionHasNoErrors();
        $this->assertSame('correios', $this->fresh($order)->shipping_method);
        $this->assertSame('Rua Nova, 1', $this->fresh($order)->shipping_address['text']);
        $this->get($this->url("/app/pedidos/{$order->id}"))->assertOk()->assertSee('Envio:')->assertSee('Conferir com o leitor');
    }

    public function test_atendente_usa_a_expedicao_e_outra_loja_nao_ve_os_pedidos(): void
    {
        $order = $this->place(['BONE' => 1]);
        $attendant = User::factory()->create();
        Membership::create(['organization_id' => $this->store->organization_id, 'user_id' => $attendant->id, 'role' => 'attendant']);
        $this->actingAs($attendant)->get($this->url('/app/expedicao'))->assertOk()->assertSee('#'.$order->number);

        $other = User::factory()->create();
        app(OpenStore::class)->open($other, 'Loja da Bia');
        $this->actingAs($other)->get($this->url("/app/expedicao/{$order->id}/conferir"))->assertNotFound();
        $this->actingAs($other)->post($this->url('/app/expedicao/despachar'), ['ids' => [$order->id]])->assertSessionHasErrors('ids');
        $this->assertSame('paid', $this->fresh($order)->status);
    }
}
