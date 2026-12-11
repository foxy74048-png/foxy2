<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\Product;
use App\Commerce\Catalog\Variant;
use App\Commerce\Channels\ChannelConnection;
use App\Commerce\Channels\ChannelQuestion;
use App\Commerce\Finance\Receivable;
use App\Commerce\Channels\Channels;
use App\Commerce\Channels\ChannelSync;
use App\Commerce\Channels\ExternalListing;
use App\Commerce\Channels\ExternalOrder;
use App\Commerce\Channels\FakeConnector;
use App\Commerce\Channels\Listing;
use App\Commerce\Channels\ListingImport;
use App\Commerce\Channels\ListingVariant;
use App\Commerce\Inventory\StockLevel;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Order;
use App\Commerce\Stores\OpenStore;
use App\Commerce\Stores\Store;
use App\Models\User;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use App\Platform\Memberships\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Hub pronto para vender (docs/09, seção 14): envio vindo do canal e espelhado, Full, margem por conta,
 * conferência do saldo no ar e trazer os anúncios que já existiam. Canal falso (FakeConnector).
 */
class ChannelHubTest extends TestCase
{
    use RefreshDatabase;

    private FakeConnector $market;

    private User $owner;

    private Store $store;

    private ChannelConnection $connection;

    /** @var array<string, Variant> */
    private array $v = [];

    protected function setUp(): void
    {
        parent::setUp();
        Channels::fake($this->market = new FakeConnector);
        $this->owner = User::factory()->create();
        $this->store = app(OpenStore::class)->open($this->owner, 'Moda da Ana');

        $this->inStore(function () {
            $catalog = app(CatalogService::class);
            $catalog->create(['name' => 'Camiseta', 'price_cents' => 8000, 'sku' => 'CAM'], ['Tamanho'], [['P', 'M']]);
            $catalog->create(['name' => 'Boné', 'price_cents' => 5000, 'sku' => 'BONE'], [], []);
            app(StockService::class)->receive(Variant::where('sku', 'CAM-P')->first(), 5);
            app(StockService::class)->receive(Variant::where('sku', 'CAM-M')->first(), 3);
            $this->v = Variant::all()->keyBy('sku')->all();
            $this->connection = ChannelConnection::create(['channel' => 'mercadolivre', 'external_account_id' => 'vendedor-1', 'name' => 'LOJA_ANA', 'access_token' => 't']);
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

    private function onHand(string $sku): int
    {
        return (int) $this->inStore(fn () => StockLevel::where('variant_id', $this->v[$sku]->id)->value('on_hand'));
    }

    private function import(string $resource): ?Order
    {
        return $this->inStore(fn () => app(ChannelSync::class)->importOrder(ChannelConnection::findOrFail($this->connection->id), $resource));
    }

    private function shirtListing(array $extra = []): Listing
    {
        return $this->inStore(function () use ($extra) {
            $listing = Listing::create($extra + ['connection_id' => $this->connection->id, 'product_id' => $this->v['CAM-P']->product_id, 'external_id' => 'MLB1',
                'title' => 'Camiseta', 'price_cents' => 8000, 'status' => 'active']);
            foreach (['CAM-P', 'CAM-M'] as $sku) {
                ListingVariant::create(['listing_id' => $listing->id, 'variant_id' => $this->v[$sku]->id, 'external_variation_id' => 'VAR-'.$sku]);
            }

            return $listing->fresh('variants');
        });
    }

    public function test_pedido_do_canal_traz_envio_prazo_endereco_e_entra_na_expedicao(): void
    {
        $this->market->orders['/orders/1'] = new ExternalOrder('1', 'paid', [['sku' => 'CAM-P', 'quantity' => 1, 'unit_price_cents' => 8990]], now(), 1200,
            buyerName: 'Bia', buyerDocument: '12345678909', shipmentId: 'ENV-1', shippingMethod: 'coleta', shipBy: now()->addDay()->startOfHour(),
            address: ['name' => 'Bia Souza', 'street' => 'Rua A', 'number' => '10', 'city' => 'Campinas', 'state' => 'SP', 'zip' => '13000-000']);

        $order = $this->import('/orders/1');
        $this->assertSame('coleta', $order->shipping_method);
        $this->assertSame('ENV-1', $order->external_shipment_id);
        $this->assertSame($this->connection->id, $order->connection_id);
        $this->assertSame(['Rua A, 10', 'Campinas / SP · CEP 13000-000'], $order->addressLines());
        $this->assertSame('12345678909', $this->inStore(fn () => $order->customer->document));
        $this->assertSame(4, $this->onHand('CAM-P'));
        $this->actingAs($this->owner)->get($this->url('/app/expedicao'))->assertSee('#'.$order->number);
    }

    public function test_envio_espelhado_do_canal_enviado_com_rastreio_e_entregue_conclui(): void
    {
        $paid = fn (?string $status, ?string $tracking = null) => new ExternalOrder('2', 'paid', [['sku' => 'CAM-M', 'quantity' => 1, 'unit_price_cents' => 8000]], now(),
            shipmentId: 'ENV-2', shippingMethod: 'agencia', shippingStatus: $status, trackingCode: $tracking);

        $this->market->orders['/orders/2'] = $paid(null);
        $order = $this->import('/orders/2');
        $this->assertSame('paid', $order->status);

        $this->market->orders['/orders/2'] = $paid('shipped', 'ML123BR');
        $this->import('/orders/2');
        $fresh = $this->inStore(fn () => Order::findOrFail($order->id));
        $this->assertSame('shipped', $fresh->status);
        $this->assertSame('ML123BR', $fresh->tracking_code);

        $this->market->orders['/orders/2'] = $paid('delivered', 'ML123BR');
        $this->import('/orders/2');
        $this->assertSame('completed', $this->inStore(fn () => Order::findOrFail($order->id))->status);
        $this->assertSame(2, $this->onHand('CAM-M')); // baixou uma vez só
    }

    public function test_pedido_do_full_nao_baixa_estoque_da_loja_nem_entra_na_expedicao(): void
    {
        $this->market->orders['/orders/3'] = new ExternalOrder('3', 'paid', [['sku' => 'CAM-P', 'quantity' => 2, 'unit_price_cents' => 8000]], now(), shippingMethod: 'full');
        $order = $this->import('/orders/3');

        $this->assertTrue($order->isFull());
        $this->assertSame(5, $this->onHand('CAM-P'));
        $this->actingAs($this->owner)->get($this->url('/app/expedicao'))->assertDontSee('#'.$order->number.'</strong>', false);
    }

    public function test_margem_de_seguranca_e_maximo_por_conta_no_saldo_enviado(): void
    {
        $listing = $this->shirtListing();
        $this->actingAs($this->owner)->post($this->url("/app/canais/conexoes/{$this->connection->id}/estoque"), ['stock_buffer' => 1, 'stock_max' => 3])
            ->assertSessionHas('status');

        $pushed = collect($this->market->stockPushes)->where('listing', $listing->id)->last()['quantities'];
        $this->assertSame(['VAR-CAM-P' => 3, 'VAR-CAM-M' => 2], $pushed); // P: 5−1=4, máx. 3; M: 3−1=2

        $this->assertSame(0, ChannelSync::quantityFor(new ChannelConnection(['settings' => ['stock_buffer' => 5]]), 2));
    }

    public function test_anuncio_no_full_nao_recebe_saldo_e_a_conferencia_so_le_o_armazem(): void
    {
        $listing = $this->shirtListing(['fulfillment' => 'full']);
        $this->market->liveStock['MLB1'] = ['VAR-CAM-P' => 40, 'VAR-CAM-M' => 12];

        $this->inStore(fn () => app(StockService::class)->receive($this->v['CAM-P'], 1));
        $this->assertSame([], collect($this->market->stockPushes)->where('listing', $listing->id)->all());

        $this->assertSame(0, $this->inStore(fn () => app(ChannelSync::class)->checkStock(ChannelConnection::findOrFail($this->connection->id))));
        $this->assertSame(40, $this->inStore(fn () => ListingVariant::where('external_variation_id', 'VAR-CAM-P')->value('channel_quantity')));
    }

    public function test_conferencia_corrige_o_saldo_que_ficou_diferente_no_canal(): void
    {
        $listing = $this->shirtListing();
        $this->inStore(fn () => ListingVariant::query()->update(['pushed_quantity' => null]));
        $this->inStore(fn () => app(ChannelSync::class)->pushStock(Listing::findOrFail($listing->id)));
        $this->market->stockPushes = [];

        // Alguém mexeu no anúncio direto no canal: P aparece 9, M está certo (3).
        $this->market->liveStock['MLB1'] = ['VAR-CAM-P' => 9, 'VAR-CAM-M' => 3];
        $fixed = $this->inStore(fn () => app(ChannelSync::class)->checkStock(ChannelConnection::findOrFail($this->connection->id)));

        $this->assertSame(1, $fixed);
        $this->assertSame([['listing' => $listing->id, 'quantities' => ['VAR-CAM-P' => 5]]], $this->market->stockPushes);
        $this->assertSame(1, $this->inStore(fn () => ChannelConnection::findOrFail($this->connection->id))->settings['stock_check']['fixed']);
    }

    public function test_trazer_anuncios_liga_pelo_sku_e_deixa_os_outros_para_ligar(): void
    {
        $this->market->listingPages = [
            [new ExternalListing('MLB10', 'Camiseta Básica', 8990, 'active', [
                ['id' => '100', 'sku' => 'cam-p', 'quantity' => 7, 'options' => ['Tamanho' => 'P']],
                ['id' => '101', 'sku' => 'CAM-M', 'quantity' => 2, 'options' => ['Tamanho' => 'M']],
            ], 'https://ml.test/MLB10')],
            [new ExternalListing('MLB11', 'Vestido Midi Floral', 15990, 'active', [
                ['id' => '200', 'sku' => 'VES-AZ-P', 'quantity' => 4, 'options' => ['Cor' => 'Azul', 'Tamanho' => 'P']],
                ['id' => '201', 'sku' => 'VES-AZ-M', 'quantity' => 1, 'options' => ['Cor' => 'Azul', 'Tamanho' => 'M']],
            ]),
                new ExternalListing('MLB12', 'Anúncio encerrado', 1000, 'closed', [['id' => null, 'sku' => 'X', 'quantity' => 0, 'options' => []]])],
        ];

        $this->actingAs($this->owner)->post($this->url("/app/canais/conexoes/{$this->connection->id}/trazer-anuncios"), ['stock_source' => 'canal'])
            ->assertRedirect($this->url('/app/anuncios/para-ligar'));

        $listing = $this->inStore(fn () => Listing::with('variants')->where('external_id', 'MLB10')->sole());
        $this->assertSame('active', $listing->status);
        $this->assertSame(['100', '101'], $listing->variants->sortBy('external_variation_id')->pluck('external_variation_id')->values()->all());
        $this->assertSame(7, $this->onHand('CAM-P')); // igualou ao que estava no ar
        $this->assertSame(2, $this->onHand('CAM-M'));
        $this->assertSame(['linked' => 1, 'pending' => 1, 'skipped' => 1], array_intersect_key($this->inStore(fn () => ChannelConnection::findOrFail($this->connection->id))->settings['listing_import'], array_flip(['linked', 'pending', 'skipped'])));

        $this->get($this->url('/app/anuncios/para-ligar'))->assertOk()->assertSee('Vestido Midi Floral')->assertSee('Azul / P (VES-AZ-P): 4 no ar');
        $this->get($this->url('/app/anuncios'))->assertSee('1 anúncio(s) trazido(s) do marketplace esperando');

        // Trazer de novo não duplica.
        $this->post($this->url("/app/canais/conexoes/{$this->connection->id}/trazer-anuncios"), ['stock_source' => 'canal']);
        $this->assertSame(1, $this->inStore(fn () => Listing::count()));
        $this->assertSame(1, $this->inStore(fn () => ListingImport::count()));
    }

    public function test_criar_produto_a_partir_do_anuncio_com_grade_sku_e_estoque_do_canal(): void
    {
        $import = $this->inStore(fn () => ListingImport::create(['connection_id' => $this->connection->id, 'external_id' => 'MLB11', 'title' => 'Vestido Midi Floral',
            'price_cents' => 15990, 'channel_status' => 'active', 'variations' => [
                ['id' => '200', 'sku' => 'VES-AZ-P', 'quantity' => 4, 'options' => ['Cor' => 'Azul', 'Tamanho' => 'P']],
                ['id' => '201', 'sku' => 'VES-AZ-M', 'quantity' => 1, 'options' => ['Cor' => 'Azul', 'Tamanho' => 'M']],
                ['id' => '202', 'sku' => '', 'quantity' => 2, 'options' => ['Cor' => 'Rosa', 'Tamanho' => 'P']],
            ]]));

        $this->actingAs($this->owner)->post($this->url("/app/anuncios/para-ligar/{$import->id}/criar-produto"))->assertSessionHas('status');

        $product = $this->inStore(fn () => Product::with('variants')->where('name', 'Vestido Midi Floral')->sole());
        $active = $product->variants->where('status', 'active');
        $this->assertCount(3, $active); // Rosa/M não veio: fica inativa
        $this->assertSame('inactive', $product->variants->first(fn ($v) => $v->options === ['Cor' => 'Rosa', 'Tamanho' => 'M'])->status);
        $this->assertTrue($active->pluck('sku')->contains('VES-AZ-P'));
        $this->assertSame(4, $this->inStore(fn () => StockLevel::where('variant_id', $active->firstWhere('sku', 'VES-AZ-P')->id)->value('on_hand')));
        $this->assertSame('linked', $this->inStore(fn () => $import->fresh()->state));
        $this->assertSame(3, $this->inStore(fn () => Listing::where('external_id', 'MLB11')->sole()->variants()->count()));
    }

    public function test_ligar_a_produto_pelos_valores_e_pedido_acha_a_peca_pelo_anuncio(): void
    {
        $import = $this->inStore(fn () => ListingImport::create(['connection_id' => $this->connection->id, 'external_id' => 'MLB20', 'title' => 'Camiseta Lisa',
            'price_cents' => 7990, 'channel_status' => 'active', 'variations' => [
                ['id' => '300', 'sku' => 'OUTRO-SKU-P', 'quantity' => 9, 'options' => ['Tamanho' => 'p']],
                ['id' => '301', 'sku' => null, 'quantity' => 9, 'options' => ['Tamanho' => 'M']],
            ]]));
        $product = $this->v['CAM-P']->product_id;

        $this->actingAs($this->owner)->post($this->url("/app/anuncios/para-ligar/{$import->id}/ligar"), ['product_id' => $product, 'stock_source' => 'foxy'])
            ->assertSessionHasNoErrors();
        $this->assertSame(5, $this->onHand('CAM-P')); // estoque do Foxy vale
        $this->assertSame(['VAR' => 5], ['VAR' => collect($this->market->stockPushes)->last()['quantities']['300']]);

        // O pedido vem com o SKU do canal, que o Foxy não conhece: acha pela variação do anúncio.
        $this->market->orders['/orders/9'] = new ExternalOrder('9', 'paid', [['sku' => 'OUTRO-SKU-P', 'quantity' => 1, 'unit_price_cents' => 7990, 'listing_id' => 'MLB20', 'variation_id' => '300']], now());
        $order = $this->import('/orders/9');
        $this->assertSame('CAM-P', $this->inStore(fn () => $order->items()->first()->sku));
        $this->assertSame(4, $this->onHand('CAM-P'));

        // Produto sem a variação: explica o que falta.
        $other = $this->inStore(fn () => ListingImport::create(['connection_id' => $this->connection->id, 'external_id' => 'MLB21', 'title' => 'X', 'price_cents' => 1,
            'channel_status' => 'active', 'variations' => [['id' => '1', 'sku' => null, 'quantity' => 1, 'options' => ['Tamanho' => 'GG']]]]));
        $this->post($this->url("/app/anuncios/para-ligar/{$other->id}/ligar"), ['product_id' => $product, 'stock_source' => 'foxy'])
            ->assertSessionHasErrors(['product_id' => 'Estas variações do anúncio não têm igual em "Camiseta": GG. Acrescente na grade do produto (ou crie o produto a partir do anúncio).']);
        $this->post($this->url("/app/anuncios/para-ligar/{$other->id}/ignorar"))->assertSessionHas('status');
        $this->assertSame('ignored', $this->inStore(fn () => $other->fresh()->state));
    }

    public function test_atendente_nao_mexe_em_anuncios_e_outra_loja_nao_ve(): void
    {
        $import = $this->inStore(fn () => ListingImport::create(['connection_id' => $this->connection->id, 'external_id' => 'MLB30', 'title' => 'Y', 'price_cents' => 1,
            'channel_status' => 'active', 'variations' => []]));
        $attendant = User::factory()->create();
        Membership::create(['organization_id' => $this->store->organization_id, 'user_id' => $attendant->id, 'role' => 'attendant']);
        $this->actingAs($attendant)->get($this->url('/app/anuncios/para-ligar'))->assertForbidden();

        $other = User::factory()->create();
        app(OpenStore::class)->open($other, 'Loja da Bia');
        $this->actingAs($other)->post($this->url("/app/anuncios/para-ligar/{$import->id}/ignorar"))->assertNotFound();
        $this->actingAs($other)->post($this->url("/app/canais/conexoes/{$this->connection->id}/estoque"), ['stock_buffer' => 1])->assertNotFound();
    }

    public function test_anunciar_em_varias_contas_com_preco_por_canal_e_titulo_no_limite(): void
    {
        $shopee = $this->inStore(fn () => ChannelConnection::create(['channel' => 'shopee', 'external_account_id' => 'loja-9', 'name' => 'ana.shopee', 'access_token' => 't']));
        $this->actingAs($this->owner)->post($this->url("/app/canais/conexoes/{$this->connection->id}/estoque"), ['price_markup_percent' => '15', 'price_add' => '6,00']);
        $product = $this->v['CAM-P']->product_id;

        $this->get($this->url('/app/anuncios/novo?produto='.$product))->assertOk()->assertSee('98,00')->assertSee('80,00'); // 80 × 1,15 + 6 no ML; Shopee sem regra
        $title = 'Camiseta Básica de Algodão Penteado Fio 30 Masculina Gola Redonda Confortável';
        $this->post($this->url('/app/anuncios'), [
            'product_id' => $product, 'title' => $title, 'connection_ids' => [$this->connection->id, $shopee->id],
            'prices' => [$this->connection->id => '', $shopee->id => '84,90'], 'variants' => [$this->v['CAM-P']->id, $this->v['CAM-M']->id], 'publish' => '1',
        ])->assertRedirect($this->url('/app/anuncios'))->assertSessionHas('status');

        $listings = $this->inStore(fn () => Listing::with('variants')->get()->keyBy('connection_id'));
        $this->assertCount(2, $listings);
        $this->assertSame(9800, $listings[$this->connection->id]->price_cents);
        $this->assertSame(8490, $listings[$shopee->id]->price_cents);
        $this->assertSame('Camiseta Básica de Algodão Penteado Fio 30 Masculina Gola', $listings[$this->connection->id]->title); // 60 do ML
        $this->assertSame($title, $listings[$shopee->id]->title);
        $this->assertSame('active', $listings[$shopee->id]->status);
        $this->assertCount(2, $this->market->published);

        $this->post($this->url('/app/anuncios'), ['product_id' => $product, 'title' => 'X', 'connection_ids' => [], 'variants' => [$this->v['CAM-P']->id]])->assertSessionHasErrors();
    }

    public function test_perguntas_do_canal_chegam_pelo_aviso_e_sao_respondidas_pelo_foxy(): void
    {
        $listing = $this->shirtListing();
        $this->market->questions['/questions/55'] = ['id' => '55', 'item_id' => 'MLB1', 'text' => 'Tem no tamanho G?', 'status' => 'open', 'asked_at' => now()->subHours(13)->toIso8601String(), 'answer' => null];
        $this->postJson($this->url('/webhooks/commerce/mercadolivre'), ['topic' => 'questions', 'resource' => '/questions/55', 'user_id' => 'vendedor-1'])->assertOk();

        $question = $this->inStore(fn () => ChannelQuestion::sole());
        $this->assertSame($listing->id, $question->listing_id);
        $this->actingAs($this->owner)->get($this->url('/app/perguntas'))->assertOk()->assertSee('Tem no tamanho G?')->assertSee('há mais de 12 h');

        $this->market->failAnswerWith = 'Mercado Livre: texto inválido';
        $this->post($this->url("/app/perguntas/{$question->id}/responder"), ['answer' => 'Oi! Temos sim.'])->assertSessionHasErrors('answer');
        $this->assertSame('open', $question->fresh()->status);

        $this->market->failAnswerWith = null;
        $this->post($this->url("/app/perguntas/{$question->id}/responder"), ['answer' => 'Oi! Temos sim.'])->assertSessionHas('status');
        $this->assertSame([['id' => '55', 'text' => 'Oi! Temos sim.']], $this->market->answers);
        $question = $question->fresh();
        $this->assertSame('answered', $question->status);
        $this->assertSame($this->owner->id, $question->answered_by);
        $this->post($this->url("/app/perguntas/{$question->id}/responder"), ['answer' => 'De novo'])->assertSessionHasErrors('answer');

        // A conferência traz as que se perderam e não reabre a que já foi respondida aqui.
        $this->market->openQuestions = [
            ['id' => '55', 'item_id' => 'MLB1', 'text' => 'Tem no tamanho G?', 'status' => 'open', 'asked_at' => null, 'answer' => null],
            ['id' => '56', 'item_id' => 'MLB9', 'text' => 'Entrega em Campinas?', 'status' => 'open', 'asked_at' => null, 'answer' => null],
        ];
        $this->artisan('commerce:canais')->assertSuccessful();
        $this->assertSame(['55' => 'answered', '56' => 'open'], $this->inStore(fn () => ChannelQuestion::orderBy('external_id')->pluck('status', 'external_id')->all()));
        $this->get($this->url('/app/perguntas?situacao=answered'))->assertSee('Oi! Temos sim.');

        // Outra loja não vê nem responde.
        $other = User::factory()->create();
        app(OpenStore::class)->open($other, 'Outra');
        $this->actingAs($other)->get($this->url('/app/perguntas'))->assertOk()->assertDontSee('Entrega em Campinas?');
        $this->post($this->url("/app/perguntas/{$question->id}/responder"), ['answer' => 'Invasão'])->assertNotFound();
    }

    public function test_repasse_do_canal_entra_no_a_receber_quando_a_conta_pede(): void
    {
        $this->market->orders['/orders/1'] = new ExternalOrder('1', 'paid', [['sku' => 'CAM-P', 'quantity' => 1, 'unit_price_cents' => 8990]], now()->startOfDay(), 1200);
        $this->import('/orders/1');
        $this->assertSame(0, $this->inStore(fn () => Receivable::count())); // desligado por padrão

        $this->actingAs($this->owner)->post($this->url("/app/canais/conexoes/{$this->connection->id}/estoque"), ['payout_receivables' => '1', 'payout_days' => '15'])->assertSessionHas('status');
        $this->market->orders['/orders/2'] = new ExternalOrder('2', 'paid', [['sku' => 'CAM-M', 'quantity' => 1, 'unit_price_cents' => 8990]], now()->startOfDay(), 1200, buyerName: 'Bia');
        $order = $this->import('/orders/2');
        $this->import('/orders/2');

        $receivable = $this->inStore(fn () => Receivable::sole());
        $this->assertSame($order->id, $receivable->order_id);
        $this->assertSame(7790, $receivable->amount_cents);
        $this->assertSame(now()->addDays(15)->toDateString(), $receivable->due_date->toDateString());
        $this->assertStringContainsString('Repasse Mercado Livre', $receivable->description);
        $this->assertNull($receivable->customer_id); // lembrete de cobrança nunca vai ao comprador do canal

        $this->market->orders['/orders/2'] = new ExternalOrder('2', 'canceled', [['sku' => 'CAM-M', 'quantity' => 1, 'unit_price_cents' => 8990]], now());
        $this->import('/orders/2');
        $this->assertSame('cancelado', $receivable->fresh()->status);
    }
}
