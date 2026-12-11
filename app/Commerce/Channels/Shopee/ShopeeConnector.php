<?php

namespace App\Commerce\Channels\Shopee;

use App\Commerce\Catalog\ProductImage;
use App\Commerce\Channels\ChannelConnection;
use App\Commerce\Channels\ChannelConnector;
use App\Commerce\Channels\ChannelError;
use App\Commerce\Channels\ExternalListing;
use App\Commerce\Channels\ExternalOrder;
use App\Commerce\Channels\ImportsListings;
use App\Commerce\Channels\Listing;
use App\Commerce\Channels\ListingVariant;
use App\Commerce\Channels\ProvidesShippingLabels;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Shopee pela Open Platform v2 (docs/09, seção 14; acesso em docs/10). Cada chamada é assinada com
 * HMAC-SHA256(partner_key, partner_id + caminho + timestamp [+ access_token + shop_id]).
 *
 * A conferir com o app aprovado (Go Live): host da região BR, atributos obrigatórios por categoria, logística
 * habilitada da loja, comprimento mínimo da descrição e o fluxo de etiqueta (create/get_result/download).
 */
class ShopeeConnector implements ChannelConnector, ImportsListings, ProvidesShippingLabels
{
    /** Situação do pedido na Shopee → paid/canceled/pending e envio. */
    private const PAID = ['READY_TO_SHIP', 'PROCESSED', 'RETRY_SHIP', 'SHIPPED', 'TO_CONFIRM_RECEIVE', 'COMPLETED'];

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        $path = '/api/v2/shop/auth_partner';
        $timestamp = time();

        // A Shopee devolve code e shop_id no endereço de retorno; o state vai junto nele.
        return $this->host().$path.'?'.http_build_query([
            'partner_id' => $this->partnerId(), 'timestamp' => $timestamp, 'sign' => $this->sign($path, $timestamp),
            'redirect' => $redirectUri.(str_contains($redirectUri, '?') ? '&' : '?').'state='.urlencode($state),
        ]);
    }

    public function connect(string $code, string $redirectUri): array
    {
        $shopId = (int) request()->query('shop_id');
        if ($shopId <= 0) {
            throw new ChannelError('A Shopee não informou a loja. Tente conectar de novo.');
        }
        $token = $this->tokenRequest('/api/v2/auth/token/get', ['code' => $code, 'shop_id' => $shopId]);
        $connection = new ChannelConnection(['external_account_id' => (string) $shopId, 'access_token' => $token['access_token']]);
        $shop = rescue(fn () => $this->call($connection, 'GET', '/api/v2/shop/get_shop_info'), [], false);

        return [
            'external_account_id' => (string) $shopId,
            'name' => $shop['shop_name'] ?? null,
            'access_token' => $token['access_token'],
            'refresh_token' => $token['refresh_token'] ?? null,
            'expires_at' => now()->addSeconds((int) ($token['expire_in'] ?? 14400)),
        ];
    }

    public function refresh(ChannelConnection $connection): void
    {
        if (! $connection->refresh_token) {
            throw new ChannelError('A autorização da Shopee venceu. Conecte a loja de novo em Marketplaces.');
        }
        $token = $this->tokenRequest('/api/v2/auth/access_token/get', ['refresh_token' => $connection->refresh_token, 'shop_id' => (int) $connection->external_account_id]);
        $connection->update([
            'access_token' => $token['access_token'],
            'refresh_token' => $token['refresh_token'] ?? $connection->refresh_token,
            'token_expires_at' => now()->addSeconds((int) ($token['expire_in'] ?? 14400)),
        ]);
    }

    public function publish(ChannelConnection $connection, Listing $listing, array $variants): array
    {
        $listing->loadMissing('product');
        $product = $listing->product;
        $images = ProductImage::with('file')->where('product_id', $product->id)->orderBy('position')->get()->filter(fn ($i) => $i->file)->take(9);
        if ($images->isEmpty()) {
            throw new ChannelError('A Shopee exige pelo menos uma foto. Envie fotos no produto.');
        }
        $imageIds = $images->map(fn ($image) => $this->uploadImage($connection, $image))->values()->all();

        $attributes = collect($listing->getAttribute('attributes') ?? [])->mapWithKeys(fn ($v, $k) => [Str::upper(trim($k)) => trim((string) $v)]);
        $category = (int) ($listing->external_category ?: $this->recommendCategory($connection, $listing->title));
        $logistics = collect($this->call($connection, 'GET', '/api/v2/logistics/get_channel_list')['logistics_channel_list'] ?? [])
            ->filter(fn ($c) => ! empty($c['enabled']))->map(fn ($c) => ['logistic_id' => $c['logistics_channel_id'], 'enabled' => true])->values()->all();
        if ($logistics === []) {
            throw new ChannelError('Nenhuma forma de envio ligada na sua loja da Shopee. Ligue em Configurações de envio no Seller Center.');
        }

        $withGrid = collect($variants)->contains(fn ($v) => ! empty($v['options']));
        $first = collect($variants)->first();
        $description = trim(strip_tags((string) $product->description)) ?: $listing->title;
        $item = $this->call($connection, 'POST', '/api/v2/product/add_item', [], array_filter([
            'item_name' => $listing->title,
            'description' => Str::limit(str_pad($description, 100, ' '), 5000, ''),
            'original_price' => $listing->price_cents / 100,
            'seller_stock' => [['stock' => $withGrid ? 0 : $first['quantity']]],
            'item_sku' => $withGrid ? null : $first['sku'],
            'category_id' => $category,
            'weight' => max(0.01, ((int) ($product->spec('weight_g') ?? 300)) / 1000),
            'dimension' => $product->spec('length_cm') ? ['package_length' => (int) ceil($product->spec('length_cm')), 'package_width' => (int) ceil($product->spec('width_cm') ?? 1), 'package_height' => (int) ceil($product->spec('height_cm') ?? 1)] : null,
            'image' => ['image_id_list' => $imageIds],
            'logistic_info' => $logistics,
            'condition' => 'NEW',
            'brand' => ['brand_id' => (int) ($attributes['BRAND_ID'] ?? 0), 'original_brand_name' => $product->brand ?: 'NoBrand'],
        ], fn ($v) => $v !== null));
        $itemId = (string) ($item['item_id'] ?? throw new ChannelError('Shopee: o anúncio não voltou com o código.'));

        if (! $withGrid) {
            return ['external_id' => $itemId, 'variations' => []];
        }

        // Grade: até 2 características (Shopee); cada combinação vira um "model".
        $names = collect($variants)->flatMap(fn ($v) => array_keys($v['options'] ?? []))->unique()->values();
        if ($names->count() > 2) {
            throw new ChannelError('A Shopee aceita no máximo 2 características na grade (ex.: Cor e Tamanho).');
        }
        $tiers = $names->map(fn ($name) => ['name' => $name, 'option_list' => collect($variants)->map(fn ($v) => $v['options'][$name] ?? null)->filter()->unique()->values()->map(fn ($o) => ['option' => (string) $o])->all()])->all();
        $models = collect($variants)->map(fn ($v) => [
            'tier_index' => $names->map(fn ($name, $i) => collect($tiers[$i]['option_list'])->search(fn ($o) => $o['option'] === (string) ($v['options'][$name] ?? '')))->all(),
            'original_price' => $listing->price_cents / 100,
            'model_sku' => $v['sku'],
            'seller_stock' => [['stock' => $v['quantity']]],
        ])->values()->all();
        $result = $this->call($connection, 'POST', '/api/v2/product/init_tier_variation', [], ['item_id' => (int) $itemId, 'tier_variation' => $tiers, 'model' => $models]);

        $bySku = collect($result['model'] ?? [])->mapWithKeys(fn ($m) => [(string) ($m['model_sku'] ?? '') => (string) $m['model_id']]);

        return ['external_id' => $itemId, 'variations' => collect($variants)->mapWithKeys(fn ($v, $id) => [$id => $bySku[$v['sku']] ?? null])->filter()->all()];
    }

    public function update(ChannelConnection $connection, Listing $listing): void
    {
        $listing->loadMissing('variants');
        $this->call($connection, 'POST', '/api/v2/product/update_item', [], ['item_id' => (int) $listing->external_id, 'item_name' => $listing->title]);
        $models = $listing->variants->pluck('external_variation_id')->filter();
        $this->call($connection, 'POST', '/api/v2/product/update_price', [], [
            'item_id' => (int) $listing->external_id,
            'price_list' => ($models->isEmpty() ? collect([0]) : $models)->map(fn ($m) => ['model_id' => (int) $m, 'original_price' => $listing->price_cents / 100])->values()->all(),
        ]);
    }

    public function pause(ChannelConnection $connection, Listing $listing, bool $paused): void
    {
        $this->call($connection, 'POST', '/api/v2/product/unlist_item', [], ['item_list' => [['item_id' => (int) $listing->external_id, 'unlist' => $paused]]]);
    }

    public function pushStock(ChannelConnection $connection, Listing $listing, array $quantities): void
    {
        $this->call($connection, 'POST', '/api/v2/product/update_stock', [], [
            'item_id' => (int) $listing->external_id,
            'stock_list' => collect($quantities)->map(fn ($q, $id) => ['model_id' => (string) $id === (string) $listing->external_id ? 0 : (int) $id, 'seller_stock' => [['stock' => $q]]])->values()->all(),
        ]);
    }

    /** Push da Shopee: confere a assinatura (Authorization = HMAC da URL + "|" + corpo) e pega o pedido. */
    public function parseNotification(Request $request): ?array
    {
        $body = (string) $request->getContent();
        $expected = hash_hmac('sha256', $request->fullUrl().'|'.$body, (string) config('services.shopee.partner_key'));
        if (! hash_equals($expected, (string) $request->header('Authorization'))) {
            return null;
        }
        $data = $request->json()->all();
        $orderSn = $data['data']['ordersn'] ?? $data['data']['order_sn'] ?? null;
        // code 3 = mudou a situação do pedido; 4 = rastreio.
        if (! $orderSn || ! in_array((int) ($data['code'] ?? 0), [3, 4], true)) {
            return null;
        }

        return ['external_account_id' => isset($data['shop_id']) ? (string) $data['shop_id'] : null, 'topic' => 'order', 'resource' => (string) $orderSn];
    }

    public function fetchOrder(ChannelConnection $connection, string $resource): ExternalOrder
    {
        $orderSn = trim($resource, '/');
        $detail = $this->call($connection, 'GET', '/api/v2/order/get_order_detail', [
            'order_sn_list' => $orderSn,
            'response_optional_fields' => 'buyer_username,item_list,recipient_address,pay_time,total_amount,order_status,ship_by_date,package_list,fulfillment_flag,shipping_carrier,estimated_shipping_fee,actual_shipping_fee',
        ]);
        $order = $detail['order_list'][0] ?? throw new ChannelError("Pedido {$orderSn} não existe na Shopee.");

        $items = collect($order['item_list'] ?? [])->map(fn ($i) => [
            'sku' => (string) (($i['model_sku'] ?? '') ?: ($i['item_sku'] ?? '')),
            'quantity' => (int) ($i['model_quantity_purchased'] ?? 1),
            'unit_price_cents' => (int) round(((float) ($i['model_discounted_price'] ?? $i['model_original_price'] ?? 0)) * 100),
            'listing_id' => (string) $i['item_id'],
            'variation_id' => ! empty($i['model_id']) ? (string) $i['model_id'] : null,
        ])->all();

        $status = $order['order_status'] ?? '';
        $escrow = in_array($status, self::PAID, true)
            ? rescue(fn () => $this->call($connection, 'GET', '/api/v2/payment/get_escrow_detail', ['order_sn' => $orderSn]), [], false) : [];
        $income = $escrow['order_income'] ?? [];
        $fee = (int) round(((float) ($income['commission_fee'] ?? 0) + (float) ($income['service_fee'] ?? 0) + (float) ($income['seller_transaction_fee'] ?? 0)) * 100);
        $tracking = in_array($status, ['SHIPPED', 'TO_CONFIRM_RECEIVE', 'COMPLETED'], true)
            ? rescue(fn () => $this->call($connection, 'GET', '/api/v2/logistics/get_tracking_number', ['order_sn' => $orderSn])['tracking_number'] ?? null, null, false) : null;
        $a = $order['recipient_address'] ?? [];

        return new ExternalOrder(
            externalId: (string) $order['order_sn'],
            status: in_array($status, self::PAID, true) ? 'paid' : (in_array($status, ['CANCELLED', 'IN_CANCEL'], true) ? 'canceled' : 'pending'),
            items: $items,
            placedAt: Carbon::createFromTimestamp((int) ($order['create_time'] ?? time()))->setTimezone(config('app.timezone')),
            feeCents: $fee,
            buyerName: $a['name'] ?? ($order['buyer_username'] ?? null),
            shipmentId: $order['package_list'][0]['package_number'] ?? null,
            shippingMethod: ($order['fulfillment_flag'] ?? '') === 'fulfilled_by_shopee' ? 'full' : 'coleta',
            shipBy: ! empty($order['ship_by_date']) ? Carbon::createFromTimestamp((int) $order['ship_by_date'])->setTimezone(config('app.timezone')) : null,
            shippingStatus: match ($status) { 'SHIPPED', 'TO_CONFIRM_RECEIVE' => 'shipped', 'COMPLETED' => 'delivered', default => null },
            trackingCode: $tracking,
            address: array_filter([
                'name' => $a['name'] ?? null, 'street' => $a['full_address'] ?? null, 'district' => $a['district'] ?? null,
                'city' => $a['city'] ?? null, 'state' => isset($a['state']) ? Str::upper(Str::limit((string) $a['state'], 2, '')) : null,
                'zip' => $a['zipcode'] ?? null, 'phone' => $a['phone'] ?? null,
            ], fn ($v) => filled($v)),
        );
    }

    public function recentOrders(ChannelConnection $connection, Carbon $since): array
    {
        $from = max($since->getTimestamp(), now()->subDays(14)->getTimestamp()); // a Shopee aceita até 15 dias por busca
        $found = [];
        $cursor = '';
        for ($page = 0; $page < 20; $page++) {
            $result = $this->call($connection, 'GET', '/api/v2/order/get_order_list', [
                'time_range_field' => 'update_time', 'time_from' => $from, 'time_to' => time(), 'page_size' => 100, 'cursor' => $cursor,
            ]);
            foreach ($result['order_list'] ?? [] as $order) {
                $found[] = (string) $order['order_sn'];
            }
            if (empty($result['more'])) {
                break;
            }
            $cursor = (string) ($result['next_cursor'] ?? '');
        }

        return $found;
    }

    public function listListings(ChannelConnection $connection, ?string $cursor): array
    {
        $result = $this->call($connection, 'GET', '/api/v2/product/get_item_list', [
            'offset' => (int) ($cursor ?? 0), 'page_size' => 50, 'item_status' => ['NORMAL', 'UNLIST'],
        ]);
        $ids = collect($result['item'] ?? [])->pluck('item_id')->all();
        if ($ids === []) {
            return ['items' => [], 'next' => null];
        }

        $base = collect($this->call($connection, 'GET', '/api/v2/product/get_item_base_info', ['item_id_list' => implode(',', $ids)])['item_list'] ?? []);
        $items = $base->map(function ($item) use ($connection) {
            $variations = [];
            if (! empty($item['has_model'])) {
                $models = $this->call($connection, 'GET', '/api/v2/product/get_model_list', ['item_id' => $item['item_id']]);
                $tiers = $models['tier_variation'] ?? [];
                foreach ($models['model'] ?? [] as $m) {
                    $variations[] = [
                        'id' => (string) $m['model_id'], 'sku' => ($m['model_sku'] ?? '') ?: null, 'quantity' => $this->stockOf($m),
                        'options' => collect($m['tier_index'] ?? [])->mapWithKeys(fn ($index, $tier) => [(string) ($tiers[$tier]['name'] ?? 'Opção') => (string) ($tiers[$tier]['option_list'][$index]['option'] ?? '')])->filter()->all(),
                    ];
                }
            } else {
                $variations[] = ['id' => null, 'sku' => ($item['item_sku'] ?? '') ?: null, 'quantity' => $this->stockOf($item), 'options' => []];
            }

            return new ExternalListing(
                externalId: (string) $item['item_id'],
                title: (string) ($item['item_name'] ?? ''),
                priceCents: (int) round(((float) ($item['price_info'][0]['original_price'] ?? 0)) * 100),
                status: match ($item['item_status'] ?? '') { 'NORMAL' => 'active', 'UNLIST' => 'paused', default => 'closed' },
                variations: $variations,
                category: isset($item['category_id']) ? (string) $item['category_id'] : null,
            );
        })->all();

        return ['items' => $items, 'next' => ! empty($result['has_next_page']) ? (string) ($result['next_offset'] ?? 0) : null];
    }

    public function channelStock(ChannelConnection $connection, Listing $listing): array
    {
        $listing->loadMissing('variants');
        if ($listing->variants->pluck('external_variation_id')->filter()->isEmpty()) {
            $item = $this->call($connection, 'GET', '/api/v2/product/get_item_base_info', ['item_id_list' => $listing->external_id])['item_list'][0] ?? [];

            return [(string) $listing->external_id => $this->stockOf($item)];
        }

        return collect($this->call($connection, 'GET', '/api/v2/product/get_model_list', ['item_id' => $listing->external_id])['model'] ?? [])
            ->mapWithKeys(fn ($m) => [(string) $m['model_id'] => $this->stockOf($m)])->all();
    }

    /**
     * Etiqueta: pede o documento de envio, espera ficar pronto (até ~10 s) e baixa o PDF. O pedido precisa
     * estar com o envio "organizado" na Shopee (coleta ou postagem escolhida).
     */
    public function shippingLabels(ChannelConnection $connection, array $shipmentIds): array
    {
        $orders = \App\Commerce\Orders\Order::where('connection_id', $connection->id)->whereIn('external_shipment_id', $shipmentIds)->get();
        $list = $orders->map(fn ($o) => ['order_sn' => $o->external_id, 'package_number' => $o->external_shipment_id])->values()->all();
        if ($list === []) {
            throw new ChannelError('Nenhum pedido da Shopee com envio para imprimir.');
        }

        $this->call($connection, 'POST', '/api/v2/logistics/create_shipping_document', [], ['order_list' => $list]);
        for ($try = 0; $try < 5; $try++) {
            $result = $this->call($connection, 'POST', '/api/v2/logistics/get_shipping_document_result', [], ['order_list' => $list]);
            if (collect($result['result_list'] ?? [])->every(fn ($r) => ($r['status'] ?? '') === 'READY')) {
                break;
            }
            if (collect($result['result_list'] ?? [])->contains(fn ($r) => ($r['status'] ?? '') === 'FAILED')) {
                throw new ChannelError('A Shopee não gerou a etiqueta. Confira se o envio foi organizado (coleta ou postagem) no pedido.');
            }
            usleep(app()->runningUnitTests() ? 0 : 2_000_000);
        }

        $path = '/api/v2/logistics/download_shipping_document';
        $response = $this->send(fn () => Http::asJson()->timeout(60)->post($this->host().$path.'?'.self::query($this->common($connection, $path)), ['order_list' => $list]));
        if ($response->failed() || str_contains((string) $response->header('Content-Type'), 'json')) {
            $this->check($response);
            throw new ChannelError('Shopee: a etiqueta ainda não está pronta. Tente de novo em alguns segundos.');
        }

        return ['content' => $response->body(), 'mime' => 'application/pdf', 'extension' => 'pdf'];
    }

    private function stockOf(array $node): int
    {
        return (int) (data_get($node, 'stock_info_v2.summary_info.total_available_stock') ?? data_get($node, 'stock_info.0.normal_stock') ?? 0);
    }

    private function uploadImage(ChannelConnection $connection, ProductImage $image): string
    {
        $content = Storage::disk($image->file->disk)->get($image->file->path);
        $path = '/api/v2/media_space/upload_image';
        $timestamp = time();
        $response = $this->send(fn () => Http::asMultipart()->timeout(60)
            ->attach('image', (string) $content, basename($image->file->path))
            ->post($this->host().$path.'?'.http_build_query(['partner_id' => $this->partnerId(), 'timestamp' => $timestamp, 'sign' => $this->sign($path, $timestamp)])));

        $json = $this->check($response);

        return (string) (data_get($json, 'response.image_info.image_id') ?? data_get($json, 'image_info.image_id') ?? throw new ChannelError('Shopee: a foto não subiu.'));
    }

    private function recommendCategory(ChannelConnection $connection, string $title): int
    {
        $found = $this->call($connection, 'GET', '/api/v2/product/category_recommend', ['item_name' => $title]);

        return (int) ($found['category_id'][0] ?? throw new ChannelError('A Shopee não sugeriu categoria para este título. Informe o código da categoria no anúncio.'));
    }

    /** Chamada de loja (com token). Token vencido: renova e tenta uma vez. */
    private function call(ChannelConnection $connection, string $method, string $path, array $query = [], ?array $body = null, bool $retried = false): array
    {
        if ($connection->exists && $connection->token_expires_at?->lt(now()->addMinutes(2))) {
            $this->refresh($connection);
        }

        $url = $this->host().$path.'?'.self::query($this->common($connection, $path) + $query);
        $response = $this->send(fn () => $method === 'GET'
            ? Http::acceptJson()->timeout(30)->get($url)
            : Http::acceptJson()->asJson()->timeout(30)->post($url, $body ?? []));

        $json = $response->json() ?? [];
        if (! $retried && $connection->exists && in_array($json['error'] ?? '', ['error_auth', 'invalid_access_token', 'invalid_acceess_token'], true)) {
            $this->refresh($connection);

            return $this->call($connection, $method, $path, $query, $body, true);
        }

        $json = $this->check($response);

        // A maioria responde dentro de "response"; algumas (get_shop_info) no topo.
        return $json['response'] ?? $json;
    }

    /** Monta a query; lista vira o mesmo nome repetido (item_status=NORMAL&item_status=UNLIST), como a Shopee pede. */
    public static function query(array $params): string
    {
        return collect($params)->flatMap(fn ($value, $key) => collect((array) $value)->map(fn ($v) => rawurlencode((string) $key).'='.rawurlencode((string) $v)))->implode('&');
    }

    private function common(ChannelConnection $connection, string $path): array
    {
        $timestamp = time();

        return [
            'partner_id' => $this->partnerId(), 'timestamp' => $timestamp, 'access_token' => $connection->access_token,
            'shop_id' => (int) $connection->external_account_id,
            'sign' => $this->sign($path, $timestamp, $connection->access_token, (int) $connection->external_account_id),
        ];
    }

    private function tokenRequest(string $path, array $body): array
    {
        $timestamp = time();
        $response = $this->send(fn () => Http::acceptJson()->asJson()->timeout(20)
            ->post($this->host().$path.'?'.http_build_query(['partner_id' => $this->partnerId(), 'timestamp' => $timestamp, 'sign' => $this->sign($path, $timestamp)]),
                $body + ['partner_id' => $this->partnerId()]));

        return $this->check($response);
    }

    public function sign(string $path, int $timestamp, ?string $accessToken = null, ?int $shopId = null): string
    {
        return hash_hmac('sha256', $this->partnerId().$path.$timestamp.($accessToken ?? '').($shopId ?? ''), (string) config('services.shopee.partner_key'));
    }

    private function partnerId(): int
    {
        return (int) config('services.shopee.partner_id');
    }

    private function host(): string
    {
        return rtrim((string) config('services.shopee.host', 'https://partner.shopeemobile.com'), '/');
    }

    private function send(callable $call): Response
    {
        try {
            return $call();
        } catch (ConnectionException) {
            throw new ChannelError('Não conseguimos falar com a Shopee agora. O Foxy tenta de novo sozinho.');
        }
    }

    /** Resposta da Shopee com "error" preenchido → ChannelError com a mensagem deles. */
    private function check(Response $response): array
    {
        $json = $response->json() ?? [];
        if ($response->successful() && blank($json['error'] ?? null)) {
            return $json;
        }

        throw new ChannelError('Shopee: '.Str::limit(($json['message'] ?? '') ?: ($json['error'] ?? 'erro '.$response->status()), 1500));
    }
}
