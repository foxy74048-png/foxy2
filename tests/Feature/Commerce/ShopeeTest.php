<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\Product;
use App\Commerce\Catalog\ProductImage;
use App\Commerce\Catalog\Variant;
use App\Commerce\Channels\ChannelConnection;
use App\Commerce\Channels\Listing;
use App\Commerce\Channels\ListingVariant;
use App\Commerce\Channels\Shopee\ShopeeConnector;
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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Conector da Shopee (Open Platform v2) com respostas no formato da API (Http::fake). Nenhum teste chama a Shopee.
 */
class ShopeeTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'https://partner.shopeemobile.com';

    private User $owner;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.shopee' => ['partner_id' => 2001234, 'partner_key' => 'chave-parceiro', 'host' => self::HOST],
            'commerce.channels.shopee.connector' => ShopeeConnector::class,
        ]);
        Storage::fake('public');
        $this->owner = User::factory()->create();
        $this->store = app(OpenStore::class)->open($this->owner, 'Moda da Ana');
        $this->inStore(function () {
            $product = app(CatalogService::class)->create(['name' => 'Camiseta', 'description' => 'Algodão penteado.', 'price_cents' => 8000, 'sku' => 'CAM', 'specs' => ['weight_g' => 250]], ['Cor', 'Tamanho'], [['Azul'], ['P', 'M']]);
            app(StockService::class)->receive(Variant::where('sku', 'CAM-AZUL-P')->first() ?? Variant::first(), 5);
            Storage::disk('public')->put('fotos/a.jpg', 'jpeg');
            $file = File::forceCreate(['id' => strtolower((string) Str::ulid()), 'organization_id' => $product->organization_id, 'owner_type' => 'commerce.product_image', 'disk' => 'public', 'path' => 'fotos/a.jpg', 'mime' => 'image/jpeg', 'size' => 4]);
            ProductImage::create(['product_id' => $product->id, 'file_id' => $file->id, 'position' => 0]);
        });
        Http::preventStrayRequests();
    }

    private function url(string $path): string
    {
        return 'http://'.config('foxy.hosts.commerce').$path;
    }

    private function inStore(callable $callback): mixed
    {
        return app(ContextStore::class)->run(ExecutionContext::forUser($this->store->organization, $this->owner->id), $callback);
    }

    private function ok(array $response): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response(['error' => '', 'message' => '', 'response' => $response]);
    }

    private function connection(): ChannelConnection
    {
        return $this->inStore(fn () => ChannelConnection::create(['channel' => 'shopee', 'external_account_id' => '777', 'name' => 'ana.store', 'access_token' => 'TOK', 'refresh_token' => 'REF', 'token_expires_at' => now()->addHours(3)]));
    }

    public function test_conectar_loja_assinando_as_chamadas(): void
    {
        Http::fake([
            self::HOST.'/api/v2/auth/token/get*' => Http::response(['access_token' => 'TOK', 'refresh_token' => 'REF', 'expire_in' => 14400, 'error' => '']),
            self::HOST.'/api/v2/shop/get_shop_info*' => Http::response(['shop_name' => 'Moda Ana Oficial', 'error' => '']),
        ]);

        $redirect = (string) $this->actingAs($this->owner)->post($this->url('/app/canais/shopee/conectar'))->headers->get('Location');
        $this->assertStringStartsWith(self::HOST.'/api/v2/shop/auth_partner?partner_id=2001234', $redirect);
        parse_str((string) parse_url($redirect, PHP_URL_QUERY), $query);
        $this->assertSame(hash_hmac('sha256', '2001234/api/v2/shop/auth_partner'.$query['timestamp'], 'chave-parceiro'), $query['sign']);
        parse_str((string) parse_url($query['redirect'], PHP_URL_QUERY), $back);

        $this->get($this->url('/app/canais/shopee/retorno?state='.$back['state'].'&code=CODE1&shop_id=777'))->assertSessionHas('status');
        $connection = $this->inStore(fn () => ChannelConnection::sole());
        $this->assertSame(['777', 'Moda Ana Oficial', 'TOK', 'REF'], [$connection->external_account_id, $connection->name, $connection->access_token, $connection->refresh_token]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/auth/token/get') && $r['code'] === 'CODE1' && $r['shop_id'] === 777 && $r['partner_id'] === 2001234);
        Http::assertSent(function (Request $r) {
            if (! str_contains($r->url(), '/shop/get_shop_info')) {
                return false;
            }
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return $q['sign'] === hash_hmac('sha256', '2001234/api/v2/shop/get_shop_info'.$q['timestamp'].'TOK777', 'chave-parceiro');
        });
    }

    public function test_publicar_com_grade_estoque_e_preco(): void
    {
        $connection = $this->connection();
        Http::fake([
            self::HOST.'/api/v2/media_space/upload_image*' => Http::response(['error' => '', 'response' => ['image_info' => ['image_id' => 'IMG1']]]),
            self::HOST.'/api/v2/product/category_recommend*' => $this->ok(['category_id' => [100017]]),
            self::HOST.'/api/v2/logistics/get_channel_list*' => $this->ok(['logistics_channel_list' => [['logistics_channel_id' => 90001, 'enabled' => true], ['logistics_channel_id' => 90002, 'enabled' => false]]]),
            self::HOST.'/api/v2/product/add_item*' => $this->ok(['item_id' => 555]),
            self::HOST.'/api/v2/product/init_tier_variation*' => $this->ok(['model' => [['model_id' => 1, 'model_sku' => 'CAM-AZUL-P'], ['model_id' => 2, 'model_sku' => 'CAM-AZUL-M']]]),
            self::HOST.'/api/v2/product/update_stock*' => $this->ok([]),
        ]);
        $product = $this->inStore(fn () => Product::sole());
        $this->actingAs($this->owner)->post($this->url('/app/anuncios'), [
            'connection_id' => $connection->id, 'product_id' => $product->id, 'title' => 'Camiseta Algodão Azul', 'price' => '79,90',
            'variants' => $this->inStore(fn () => Variant::pluck('id')->all()), 'publish' => '1',
        ])->assertSessionHasNoErrors();

        $listing = $this->inStore(fn () => Listing::with('variants.variant')->sole());
        $this->assertSame(['active', '555'], [$listing->status, $listing->external_id], (string) $listing->last_error);
        $this->assertSame(['1', '2'], $listing->variants->sortBy('variant.sku')->pluck('external_variation_id')->reverse()->values()->all());
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/product/add_item') && $r['category_id'] === 100017 && $r['weight'] === 0.25
            && $r['image']['image_id_list'] === ['IMG1'] && $r['logistic_info'] === [['logistic_id' => 90001, 'enabled' => true]] && $r['original_price'] === 79.9);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/init_tier_variation') && $r['tier_variation'][0]['name'] === 'Cor'
            && $r['tier_variation'][1]['option_list'] === [['option' => 'P'], ['option' => 'M']] && $r['model'][0]['tier_index'] === [0, 0]);

        // Estoque muda → update_stock por model.
        $this->inStore(fn () => app(StockService::class)->receive(Variant::where('sku', 'CAM-AZUL-M')->first(), 2));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/product/update_stock') && $r['item_id'] === 555 && $r['stock_list'] === [['model_id' => 2, 'seller_stock' => [['stock' => 2]]]]);
    }

    public function test_pedido_com_taxa_envio_prazo_e_endereco_entra_pelo_push_assinado(): void
    {
        $this->connection();
        Http::fake([
            self::HOST.'/api/v2/order/get_order_detail*' => $this->ok(['order_list' => [[
                'order_sn' => '2612110ABC', 'order_status' => 'READY_TO_SHIP', 'create_time' => 1765450800, 'ship_by_date' => 1765623600,
                'fulfillment_flag' => 'fulfilled_by_local_seller', 'package_list' => [['package_number' => 'PKG1']],
                'item_list' => [['item_id' => 555, 'model_id' => 1, 'item_sku' => '', 'model_sku' => 'CAM-AZUL-P', 'model_quantity_purchased' => 1, 'model_discounted_price' => 79.9]],
                'recipient_address' => ['name' => 'Carla', 'phone' => '5511999', 'full_address' => 'Rua A, 10', 'district' => 'Centro', 'city' => 'Campinas', 'state' => 'SP', 'zipcode' => '13000000'],
            ]]]),
            self::HOST.'/api/v2/payment/get_escrow_detail*' => $this->ok(['order_income' => ['commission_fee' => 11.2, 'service_fee' => 3.5]]),
        ]);
        $body = json_encode(['code' => 3, 'shop_id' => 777, 'timestamp' => time(), 'data' => ['ordersn' => '2612110ABC', 'status' => 'READY_TO_SHIP']]);
        $url = $this->url('/webhooks/commerce/shopee');

        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'assinatura-errada'], $body)->assertOk();
        $this->assertSame(0, $this->inStore(fn () => Order::count()));

        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => hash_hmac('sha256', $url.'|'.$body, 'chave-parceiro')], $body)->assertOk();
        $order = $this->inStore(fn () => Order::with('items')->sole());
        $this->assertSame(['shopee', '2612110ABC', 'paid', 'coleta', 'PKG1', 1470], [$order->channel, $order->external_id, $order->status, $order->shipping_method, $order->external_shipment_id, $order->fee_cents]);
        $this->assertSame('CAM-AZUL-P', $order->items->first()->sku);
        $this->assertSame(['name' => 'Carla', 'street' => 'Rua A, 10', 'district' => 'Centro', 'city' => 'Campinas', 'state' => 'SP', 'zip' => '13000000', 'phone' => '5511999'], $order->shipping_address);
        $this->assertSame(1765623600, $order->ship_by->getTimestamp());
    }

    public function test_trazer_anuncios_saldo_no_ar_e_etiqueta(): void
    {
        $connection = $this->connection();
        Http::fake([
            self::HOST.'/api/v2/product/get_item_list*' => $this->ok(['item' => [['item_id' => 555], ['item_id' => 556]], 'has_next_page' => true, 'next_offset' => 50]),
            self::HOST.'/api/v2/product/get_item_base_info*' => $this->ok(['item_list' => [
                ['item_id' => 555, 'item_name' => 'Camiseta', 'item_status' => 'NORMAL', 'has_model' => true, 'price_info' => [['original_price' => 79.9]], 'category_id' => 100017],
                ['item_id' => 556, 'item_name' => 'Bolsa', 'item_status' => 'UNLIST', 'has_model' => false, 'item_sku' => 'BOL', 'price_info' => [['original_price' => 99]], 'stock_info_v2' => ['summary_info' => ['total_available_stock' => 3]]],
            ]]),
            self::HOST.'/api/v2/product/get_model_list*' => $this->ok(['tier_variation' => [['name' => 'Cor', 'option_list' => [['option' => 'Azul']]], ['name' => 'Tamanho', 'option_list' => [['option' => 'P']]]],
                'model' => [['model_id' => 1, 'model_sku' => 'CAM-AZUL-P', 'tier_index' => [0, 0], 'stock_info_v2' => ['summary_info' => ['total_available_stock' => 4]]]]]),
            self::HOST.'/api/v2/logistics/create_shipping_document*' => $this->ok([]),
            self::HOST.'/api/v2/logistics/get_shipping_document_result*' => $this->ok(['result_list' => [['order_sn' => 'SN1', 'status' => 'READY']]]),
            self::HOST.'/api/v2/logistics/download_shipping_document*' => Http::response('%PDF-shopee', 200, ['Content-Type' => 'application/pdf']),
        ]);
        $shopee = app(ShopeeConnector::class);

        $page = $this->inStore(fn () => $shopee->listListings($connection, null));
        $this->assertSame('50', $page['next']);
        [$shirt, $bag] = $page['items'];
        $this->assertSame([['id' => '1', 'sku' => 'CAM-AZUL-P', 'quantity' => 4, 'options' => ['Cor' => 'Azul', 'Tamanho' => 'P']]], $shirt->variations);
        $this->assertSame(['paused', 7990], [$bag->status, $shirt->priceCents]);
        $this->assertSame([['id' => null, 'sku' => 'BOL', 'quantity' => 3, 'options' => []]], $bag->variations);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'get_item_list') && str_contains($r->url(), 'item_status=NORMAL&item_status=UNLIST'));

        $listing = $this->inStore(function () use ($connection) {
            $listing = Listing::create(['connection_id' => $connection->id, 'product_id' => Product::sole()->id, 'external_id' => '555', 'title' => 'C', 'price_cents' => 1, 'status' => 'active']);
            ListingVariant::create(['listing_id' => $listing->id, 'variant_id' => Variant::first()->id, 'external_variation_id' => '1']);

            return $listing;
        });
        $this->assertSame(['1' => 4], $this->inStore(fn () => $shopee->channelStock($connection, $listing)));

        $this->inStore(fn () => Order::forceCreate(['id' => strtolower((string) Str::ulid()), 'organization_id' => $connection->organization_id, 'number' => 1, 'channel' => 'shopee', 'external_id' => 'SN1',
            'status' => 'paid', 'subtotal_cents' => 1, 'total_cents' => 1, 'placed_at' => now(), 'connection_id' => $connection->id, 'external_shipment_id' => 'PKG9']));
        $file = $this->inStore(fn () => $shopee->shippingLabels($connection, ['PKG9']));
        $this->assertSame('%PDF-shopee', $file['content']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'create_shipping_document') && $r['order_list'] === [['order_sn' => 'SN1', 'package_number' => 'PKG9']]);
    }

    public function test_sem_as_chaves_a_shopee_fica_em_breve(): void
    {
        config(['commerce.channels.shopee.connector' => null]);
        $this->actingAs($this->owner)->get($this->url('/app/canais'))->assertOk()->assertSee('A ligação com o Shopee está sendo construída.');
    }
}
