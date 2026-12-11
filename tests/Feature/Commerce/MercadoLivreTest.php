<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\Product;
use App\Commerce\Catalog\ProductImage;
use App\Commerce\Catalog\Variant;
use App\Commerce\Channels\ChannelConnection;
use App\Commerce\Channels\InboxItem;
use App\Commerce\Channels\Listing;
use App\Commerce\Channels\MercadoLivre\MercadoLivreConnector;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Order;
use App\Commerce\Stores\OpenStore;
use App\Commerce\Stores\Store;
use App\Models\User;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use App\Platform\Files\File;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Foxy Commerce, fatia 8: conector do Mercado Livre, testado com respostas no formato da API
 * (Http::fake). Nenhum teste chama o Mercado Livre de verdade.
 */
class MercadoLivreTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.mercadolibre.com';

    private User $owner;

    private Store $store;

    private array $routes = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.mercadolivre' => ['client_id' => 'APP123', 'client_secret' => 'segredo'],
            'commerce.channels.mercadolivre.connector' => MercadoLivreConnector::class,
        ]);
        $this->owner = User::factory()->create();
        $this->store = app(OpenStore::class)->open($this->owner, 'Moda da Ana');
        $this->inStore(function () {
            app(CatalogService::class)->create(['name' => 'Camiseta Básica', 'brand' => 'Ana', 'description' => 'Algodão.', 'price_cents' => 8000, 'sku' => 'CAM'], ['Tamanho'], [['P', 'M']]);
            app(StockService::class)->receive(Variant::where('sku', 'CAM-P')->first(), 5);
            app(StockService::class)->receive(Variant::where('sku', 'CAM-M')->first(), 3);
        });

        $this->routes = [
            self::API.'/oauth/token' => Http::response(['access_token' => 'APP_USR-1', 'refresh_token' => 'TG-1', 'expires_in' => 21600, 'user_id' => 123]),
            self::API.'/users/me' => Http::response(['id' => 123, 'nickname' => 'MODA_ANA']),
            self::API.'/sites/MLB/domain_discovery/search*' => Http::response([['category_id' => 'MLB31447', 'category_name' => 'Camisetas']]),
            self::API.'/items' => Http::response(['id' => 'MLB999', 'variations' => [
                ['id' => 111, 'attributes' => [['id' => 'SELLER_SKU', 'value_name' => 'CAM-P']]],
                ['id' => 222, 'attributes' => [['id' => 'SELLER_SKU', 'value_name' => 'CAM-M']]],
            ]], 201),
            self::API.'/items/MLB999/description' => Http::response(['text' => ''], 201),
            self::API.'/items/MLB999/variations/*' => Http::response(['id' => 222]),
            self::API.'/items/MLB999' => Http::response(['id' => 'MLB999']),
            self::API.'/orders/search*' => Http::response(['results' => [['id' => 2000002]]]),
            self::API.'/orders/2000001' => Http::response($this->mlOrder(2000001, ['seller_sku' => 'CAM-M'])),
            self::API.'/orders/2000002' => Http::response($this->mlOrder(2000002, ['seller_sku' => null])),
        ];
        Http::preventStrayRequests();
    }

    /** Respostas do Mercado Livre neste teste (as trocadas vêm antes: a primeira que casa vale). */
    private function fakeMl(array $overrides = []): void
    {
        Http::fake($overrides + $this->routes);
    }

    private function mlOrder(int $id, array $item): array
    {
        return [
            'id' => $id, 'status' => 'paid', 'date_created' => '2026-11-08T10:15:00.000-03:00', 'total_amount' => 89.9,
            'order_items' => [['item' => ['id' => 'MLB999', 'variation_id' => 222] + $item, 'quantity' => 1, 'unit_price' => 89.9, 'sale_fee' => 14.38]],
            'buyer' => ['id' => 555, 'nickname' => 'CARLA_S', 'first_name' => 'Carla', 'last_name' => 'Souza'],
        ];
    }

    private function url(string $path): string
    {
        return 'http://'.config('foxy.hosts.commerce').$path;
    }

    private function inStore(callable $callback): mixed
    {
        return app(ContextStore::class)->run(ExecutionContext::forUser($this->store->organization, $this->owner->id), $callback);
    }

    private function connect()
    {
        $redirect = (string) $this->actingAs($this->owner)->post($this->url('/app/canais/mercadolivre/conectar'))->headers->get('Location');
        parse_str((string) parse_url($redirect, PHP_URL_QUERY), $query);

        return [$redirect, $this->get($this->url('/app/canais/mercadolivre/retorno?code=TG-CODE&state='.$query['state']))];
    }

    private function publish(): Listing
    {
        $this->connect();
        $product = $this->inStore(fn () => Product::sole());
        $variants = $this->inStore(fn () => Variant::pluck('id')->all());
        $this->post($this->url('/app/anuncios'), [
            'connection_id' => $this->inStore(fn () => ChannelConnection::sole()->id), 'product_id' => $product->id,
            'title' => 'Camiseta Básica Algodão Masculina', 'price' => '89,90', 'variants' => $variants, 'publish' => '1',
            'channel_attributes' => "GENDER=Masculino\nLISTING_TYPE=gold_pro",
        ])->assertSessionHasNoErrors();

        return $this->inStore(fn () => Listing::with('variants.variant')->sole());
    }

    public function test_cada_variacao_vai_com_as_suas_fotos(): void
    {
        $this->fakeMl();
        $this->inStore(function () {
            $product = Product::sole();
            foreach ([[null, null, 'geral'], ['Tamanho', 'P', 'so-p']] as $i => [$name, $value, $file]) {
                $stored = File::forceCreate(['id' => strtolower((string) Str::ulid()), 'organization_id' => $product->organization_id,
                    'owner_type' => 'commerce.product_image', 'disk' => 'public', 'path' => "fotos/{$file}.jpg", 'mime' => 'image/jpeg', 'size' => 1]);
                ProductImage::create(['product_id' => $product->id, 'file_id' => $stored->id, 'position' => $i, 'option_name' => $name, 'option_value' => $value]);
            }
        });

        $this->publish();

        Http::assertSent(function (Request $r) {
            if ($r->url() !== self::API.'/items' || $r->method() !== 'POST') {
                return false;
            }
            $variations = collect($r['variations'])->keyBy(fn ($v) => $v['attributes'][0]['value_name']);

            return count($r['pictures']) === 2
                && count($variations['CAM-P']['picture_ids']) === 2 && str_ends_with($variations['CAM-P']['picture_ids'][0], 'so-p.jpg')
                && count($variations['CAM-M']['picture_ids']) === 1 && str_ends_with($variations['CAM-M']['picture_ids'][0], 'geral.jpg');
        });
    }

    public function test_sem_as_chaves_no_env_o_mercado_livre_fica_em_breve(): void
    {
        $this->fakeMl();
        config(['commerce.channels.mercadolivre.connector' => null]);
        $this->actingAs($this->owner)->get($this->url('/app/canais'))->assertOk()->assertSee('em breve');
        $this->post($this->url('/app/canais/mercadolivre/conectar'))->assertNotFound();
    }

    public function test_conectar_pela_autorizacao_do_mercado_livre(): void
    {
        $this->fakeMl();
        [$redirect, $callback] = $this->connect();

        $this->assertStringStartsWith('https://auth.mercadolivre.com.br/authorization?', $redirect);
        $this->assertStringContainsString('client_id=APP123', $redirect);
        $this->assertStringContainsString(urlencode($this->url('/app/canais/mercadolivre/retorno')), $redirect);
        $callback->assertRedirect($this->url('/app/canais'))->assertSessionHas('status');

        $connection = $this->inStore(fn () => ChannelConnection::sole());
        $this->assertSame('123', $connection->external_account_id);
        $this->assertSame('MODA_ANA', $connection->name);
        $this->assertSame('TG-1', $connection->refresh_token);
        Http::assertSent(fn (Request $r) => $r->url() === self::API.'/oauth/token' && $r['grant_type'] === 'authorization_code' && $r['client_secret'] === 'segredo' && $r['code'] === 'TG-CODE');
    }

    public function test_publicar_com_variacoes_sku_e_categoria_sugerida(): void
    {
        $this->fakeMl();
        $listing = $this->publish();

        $this->assertSame('active', $listing->status);
        $this->assertSame('MLB999', $listing->external_id);
        $this->assertSame(['CAM-M' => '222', 'CAM-P' => '111'], $listing->variants->mapWithKeys(fn ($lv) => [$lv->variant->sku => $lv->external_variation_id])->sortKeys()->all());

        Http::assertSent(function (Request $r) {
            if ($r->url() !== self::API.'/items' || $r->method() !== 'POST') {
                return false;
            }
            $variations = collect($r['variations'])->keyBy(fn ($v) => $v['attributes'][0]['value_name']);

            return $r['category_id'] === 'MLB31447' && $r['price'] == 89.9 && $r['currency_id'] === 'BRL' && $r['listing_type_id'] === 'gold_pro'
                && collect($r['attributes'])->contains(fn ($a) => $a['id'] === 'GENDER' && $a['value_name'] === 'Masculino')
                && collect($r['attributes'])->contains(fn ($a) => $a['id'] === 'BRAND' && $a['value_name'] === 'Ana')
                && $variations['CAM-P']['available_quantity'] === 5 && $variations['CAM-M']['available_quantity'] === 3
                && $variations['CAM-M']['attribute_combinations'] === [['id' => 'SIZE', 'value_name' => 'M']];
        });
        Http::assertSent(fn (Request $r) => $r->url() === self::API.'/items/MLB999/description' && $r['plain_text'] === 'Algodão.');
    }

    public function test_erro_do_mercado_livre_vai_para_o_anuncio(): void
    {
        $this->fakeMl([self::API.'/items' => Http::response(['message' => 'Validation error', 'error' => 'validation_error', 'status' => 400,
            'cause' => [['code' => 'item.attribute.missing_required', 'message' => 'The attributes [SIZE_GRID_ID] are required for category MLB31447.']]], 400)]);

        $listing = $this->publish();
        $this->assertSame('error', $listing->status);
        $this->assertStringContainsString('SIZE_GRID_ID', $listing->last_error);
        $this->assertStringStartsWith('Mercado Livre:', $listing->last_error);
    }

    public function test_estoque_vai_por_variacao(): void
    {
        $this->fakeMl();
        $this->publish();
        $this->post($this->url('/app/estoque/entrada'), ['items' => [['sku' => 'CAM-M', 'quantity' => 4]]])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === self::API.'/items/MLB999/variations/222' && $r['available_quantity'] === 7);
        Http::assertNotSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === self::API.'/items/MLB999/variations/111');
    }

    public function test_aviso_de_pedido_do_mercado_livre_vira_pedido_com_taxa(): void
    {
        $this->fakeMl();
        $this->publish();
        $this->postJson($this->url('/webhooks/commerce/mercadolivre'), ['resource' => '/orders/2000001', 'user_id' => 123, 'topic' => 'orders_v2', 'application_id' => 1])->assertOk();
        // Outros tópicos (ex.: mensagens) são ignorados; perguntas têm teste próprio.
        $this->postJson($this->url('/webhooks/commerce/mercadolivre'), ['resource' => '/messages/1', 'user_id' => 123, 'topic' => 'messages'])->assertOk();

        $order = $this->inStore(fn () => Order::with('customer', 'items')->sole());
        $this->assertSame('2000001', $order->external_id);
        $this->assertSame(8990, $order->total_cents);
        $this->assertSame(1438, $order->fee_cents);
        $this->assertSame('Carla Souza', $order->customer->name);
        $this->assertSame('CAM-M', $order->items[0]->sku);
        $this->assertSame(1, InboxItem::count());
    }

    public function test_conferencia_acha_o_pedido_e_o_sku_pela_variacao_quando_o_canal_nao_manda(): void
    {
        $this->fakeMl();
        $this->publish();
        $this->artisan('commerce:canais')->assertSuccessful();

        $order = $this->inStore(fn () => Order::with('items')->sole());
        $this->assertSame('2000002', $order->external_id);
        $this->assertSame('CAM-M', $order->items[0]->sku);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), self::API.'/orders/search') && $r['seller'] === '123');
    }

    public function test_token_vencido_renova_com_o_refresh_token_novo(): void
    {
        $this->fakeMl([self::API.'/oauth/token' => Http::sequence()
            ->push(['access_token' => 'APP_USR-1', 'refresh_token' => 'TG-1', 'expires_in' => 21600, 'user_id' => 123])
            ->push(['access_token' => 'APP_USR-2', 'refresh_token' => 'TG-2', 'expires_in' => 21600, 'user_id' => 123])]);
        $this->connect();
        $this->inStore(fn () => ChannelConnection::sole()->update(['token_expires_at' => now()->subMinute()]));

        $this->artisan('commerce:canais')->assertSuccessful();

        $connection = $this->inStore(fn () => ChannelConnection::sole());
        $this->assertSame('APP_USR-2', $connection->access_token);
        $this->assertSame('TG-2', $connection->refresh_token);
        Http::assertSent(fn (Request $r) => $r->url() === self::API.'/oauth/token' && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'TG-1');
    }

    public function test_pedido_com_envio_traz_logistica_prazo_endereco_rastreio_e_cpf(): void
    {
        $order = $this->mlOrder(2000003, ['seller_sku' => 'CAM-P']) + ['shipping' => ['id' => 4400], 'pack_id' => 900];
        $this->fakeMl([
            self::API.'/orders/2000003/billing_info' => Http::response(['buyer' => ['billing_info' => ['identification' => ['type' => 'CPF', 'number' => '123.456.789-09']]]]),
            self::API.'/orders/2000003' => Http::response($order),
            self::API.'/shipments/4400' => Http::response([
                'id' => 4400, 'order_id' => 2000003, 'status' => 'ready_to_ship', 'tracking_number' => null,
                'logistic' => ['type' => 'cross_docking'],
                'lead_time' => ['estimated_handling_limit' => ['date' => '2026-12-12T23:59:00.000-03:00']],
                'destination' => ['receiver_name' => 'Carla Souza', 'receiver_phone' => '1199999', 'shipping_address' => [
                    'street_name' => 'Rua A', 'street_number' => 10, 'comment' => 'ap 2', 'neighborhood' => ['name' => 'Centro'],
                    'city' => ['name' => 'Campinas'], 'state' => ['id' => 'BR-SP'], 'zip_code' => '13000000']],
            ]),
        ]);
        $this->connect();

        $external = $this->inStore(fn () => app(MercadoLivreConnector::class)->fetchOrder(ChannelConnection::sole(), '/orders/2000003'));
        $this->assertSame('coleta', $external->shippingMethod);
        $this->assertSame('4400', $external->shipmentId);
        $this->assertSame('2026-12-12 23:59', $external->shipBy->format('Y-m-d H:i'));
        $this->assertSame(['name' => 'Carla Souza', 'street' => 'Rua A', 'number' => '10', 'complement' => 'ap 2', 'district' => 'Centro',
            'city' => 'Campinas', 'state' => 'SP', 'zip' => '13000000', 'phone' => '1199999'], $external->address);
        $this->assertSame('12345678909', $external->buyerDocument);
        $this->assertSame('MLB999', $external->items[0]['listing_id']);
        $this->assertSame('222', $external->items[0]['variation_id']);
        $this->assertSame('900', $external->packId);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/shipments/4400') && $r->hasHeader('x-format-new', 'true'));

        // Aviso de envio (tópico shipments) acha o pedido pelo envio.
        $this->assertSame(['external_account_id' => '123', 'topic' => 'shipments', 'resource' => '/shipments/4400'],
            app(MercadoLivreConnector::class)->parseNotification(\Illuminate\Http\Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['topic' => 'shipments', 'resource' => '/shipments/4400', 'user_id' => 123]))));
        $viaShipment = $this->inStore(fn () => app(MercadoLivreConnector::class)->fetchOrder(ChannelConnection::sole(), '/shipments/4400'));
        $this->assertSame('2000003', $viaShipment->externalId);
    }

    public function test_full_e_etiquetas_em_pdf(): void
    {
        $this->fakeMl([
            self::API.'/shipment_labels*' => Http::response('%PDF-1.4 etiquetas', 200, ['Content-Type' => 'application/pdf']),
        ]);
        $this->connect();

        $file = $this->inStore(fn () => app(MercadoLivreConnector::class)->shippingLabels(ChannelConnection::sole(), ['4400', '4401', '4400']));
        $this->assertSame('%PDF-1.4 etiquetas', $file['content']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/shipment_labels') && $r['shipment_ids'] === '4400,4401' && $r['response_type'] === 'pdf');
    }

    public function test_listar_anuncios_existentes_e_ler_o_saldo_no_ar(): void
    {
        $this->fakeMl([
            self::API.'/users/123/items/search*' => Http::sequence()
                ->push(['results' => ['MLB1', 'MLB2'], 'scroll_id' => 'SCROLL-1'])
                ->push(['results' => [], 'scroll_id' => 'SCROLL-2']),
            self::API.'/items?*' => Http::response([
                ['code' => 200, 'body' => ['id' => 'MLB1', 'title' => 'Vestido', 'price' => 159.9, 'status' => 'active', 'permalink' => 'https://ml/1', 'category_id' => 'MLB1',
                    'shipping' => ['logistic_type' => 'fulfillment'], 'variations' => [
                        ['id' => 11, 'available_quantity' => 4, 'attribute_combinations' => [['id' => 'COLOR', 'name' => 'Cor', 'value_name' => 'Azul']],
                            'attributes' => [['id' => 'SELLER_SKU', 'value_name' => 'VES-AZ']]],
                    ]]],
                ['code' => 200, 'body' => ['id' => 'MLB2', 'title' => 'Bolsa', 'price' => 99, 'status' => 'paused', 'available_quantity' => 2, 'seller_custom_field' => 'BOL-1', 'variations' => []]],
            ]),
            self::API.'/items/MLB1*' => Http::response(['id' => 'MLB1', 'variations' => [['id' => 11, 'available_quantity' => 3]]]),
        ]);
        $this->connect();
        $connector = app(MercadoLivreConnector::class);

        $page = $this->inStore(fn () => $connector->listListings(ChannelConnection::sole(), null));
        $this->assertSame('SCROLL-1', $page['next']);
        [$dress, $bag] = $page['items'];
        $this->assertSame('full', $dress->fulfillment);
        $this->assertSame(15990, $dress->priceCents);
        $this->assertSame([['id' => '11', 'sku' => 'VES-AZ', 'quantity' => 4, 'options' => ['Cor' => 'Azul']]], $dress->variations);
        $this->assertSame('paused', $bag->status);
        $this->assertSame([['id' => null, 'sku' => 'BOL-1', 'quantity' => 2, 'options' => []]], $bag->variations);
        $this->assertSame(['items' => [], 'next' => null], $this->inStore(fn () => $connector->listListings(ChannelConnection::sole(), 'SCROLL-1')));

        $listing = new Listing(['external_id' => 'MLB1']);
        $this->assertSame(['11' => 3], $this->inStore(fn () => $connector->channelStock(ChannelConnection::sole(), $listing)));
    }

    public function test_perguntas_do_mercado_livre_ler_listar_e_responder(): void
    {
        $this->fakeMl([
            self::API.'/questions/search*' => Http::response(['total' => 1, 'questions' => [
                ['id' => 901, 'item_id' => 'MLB999', 'status' => 'UNANSWERED', 'text' => 'Serve em 1,80 m?', 'date_created' => '2026-12-10T09:00:00.000-04:00', 'answer' => null],
            ]]),
            self::API.'/questions/902*' => Http::response(['id' => 902, 'item_id' => 'MLB999', 'status' => 'ANSWERED', 'text' => 'Tem azul?', 'answer' => ['text' => 'Temos.', 'status' => 'ACTIVE']]),
            self::API.'/answers' => Http::response(['id' => 901, 'status' => 'ANSWERED']),
        ]);
        $this->connect();
        $connector = app(MercadoLivreConnector::class);
        $connection = $this->inStore(fn () => ChannelConnection::sole());

        $open = $this->inStore(fn () => $connector->openQuestions($connection));
        $this->assertSame([['id' => '901', 'item_id' => 'MLB999', 'text' => 'Serve em 1,80 m?', 'status' => 'open', 'asked_at' => '2026-12-10T09:00:00.000-04:00', 'answer' => null]], $open);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/questions/search') && $r['seller_id'] === '123' && $r['status'] === 'UNANSWERED');

        $answered = $this->inStore(fn () => $connector->fetchQuestion($connection, '/questions/902'));
        $this->assertSame(['answered', 'Temos.'], [$answered['status'], $answered['answer']]);

        $this->inStore(fn () => $connector->answerQuestion($connection, '901', 'Serve sim!'));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/answers') && $r['question_id'] === 901 && $r['text'] === 'Serve sim!');
    }
}
