<?php

namespace App\Commerce\Console;

use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\ProductImage;
use App\Commerce\Catalog\Variant;
use App\Commerce\City\CityRequest;
use App\Commerce\City\Courier;
use App\Commerce\City\Review;
use App\Commerce\Commerce;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Customer;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderService;
use App\Commerce\Returns\ReturnService;
use App\Commerce\Stores\OpenStore;
use App\Commerce\Stores\Store;
use App\Models\User;
use App\Platform\Billing\Subscription;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use App\Platform\Files\File;
use App\Platform\Organizations\Organization;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Cidade de demonstração do Commerce da Cidade: sete lojas fictícias com produtos, pedidos, avaliações, entregadores
 * e pedidos de moradores, para mostrar o produto. Fica fora da lista de cidades, do Google e dos números da Foxy;
 * o Pix é inválido de propósito e nenhum e-mail sai dos pedidos.
 */
class CreateCityDemo extends Command
{
    protected $signature = 'commerce:cidade-demo {--email=demo.cidade@foxy.net.br} {--senha=} {--whatsapp= : número com DDD que recebe as conversas das lojas da demonstração} {--fresh : apaga a demonstração e cria de novo}';

    protected $description = 'Cria (ou recria) a cidade de demonstração do Commerce da Cidade';

    private const CITY_NAME = 'Poços de Caldas (exemplo)';

    /** Sem --whatsapp: número que não existe, para nenhuma pessoa real receber mensagem de demonstração. */
    private const NO_WHATSAPP = '35900000000';

    /** nome, segmento, cor, só online, bairro, entrega hoje, modo, produtos (nome => preço em centavos). O primeiro é a loja do login. */
    private const STORES = [
        ['Ateliê Flor de Lis', 'moda', '#9d3b63', false, 'Centro', true, 'loja', ['Vestido midi floral' => 15990, 'Blusa de linho' => 11990, 'Saia plissada' => 12990, 'Camisa social' => 13990]],
        ['Casa da Vila', 'casa', '#2f6f6a', true, null, true, 'loja', ['Vaso de cerâmica' => 6990, 'Manta de tricô' => 13990, 'Luminária de mesa' => 11990, 'Jogo de xícaras' => 8990]],
        ['Pet Amigo', 'pet', '#a35a1c', false, 'Zona Sul', false, 'loja', ['Cama para cachorro' => 12990, 'Coleira de couro' => 4990, 'Comedouro duplo' => 5990, 'Bolinha de brincar' => 1590]],
        ['Passo Certo', 'calcados', '#3c5a94', false, 'Centro', true, 'loja', ['Tênis casual' => 18990, 'Sandália de tiras' => 9990, 'Bota de cano curto' => 21990, 'Bolsa tiracolo' => 14990]],
        ['Papel e Fita', 'presentes', '#5b4a9e', true, null, false, 'catalogo', ['Caderno artesanal' => 3990, 'Caixa de presente' => 2490, 'Kit de canetas' => 2990, 'Cartões para presente' => 1290]],
        ['Estação Infantil', 'infantil', '#3b8383', false, 'Zona Leste', true, 'loja', ['Body de bebê' => 4590, 'Blocos de montar' => 7990, 'Urso de pelúcia' => 6990, 'Livro infantil' => 3490]],
        ['Constrói Fácil', 'ferramentas', '#7a5a1e', false, 'Zona Oeste', true, 'loja', ['Cimento 50 kg' => 4290, 'Tinta branca 18 L' => 28990, 'Furadeira de impacto' => 24990, 'Torneira de cozinha' => 8990]],
    ];

    /** Distância de cada loja ao centro da cidade de exemplo, em graus (mais ou menos 0,5 a 8 km). */
    private const PLACES = [[0.003, 0.003], [-0.012, 0.006], [-0.028, -0.01], [0.005, -0.004], [0.01, 0.017], [0.02, 0.042], [0.03, -0.062]];

    private const PEOPLE = ['Ana', 'Bruno', 'Carla', 'Diego', 'Elisa', 'Fábio', 'Gabriela', 'Hugo', 'Isabela', 'João', 'Larissa', 'Marcos', 'Paula', 'Rafael'];

    private const COMMENTS = [
        'Pedi de manhã e chegou à tarde. Muito bom!', 'Atendimento atencioso, tirou todas as dúvidas no WhatsApp.', 'Produto igual à foto. Vou comprar de novo.',
        'Troquei o tamanho no mesmo dia, sem complicação.', 'Bom saber que dá para comprar daqui sem sair de casa.', null,
    ];

    public function handle(ContextStore $contexts, OpenStore $opener): int
    {
        $email = Str::lower((string) $this->option('email'));
        $existing = Organization::where('integration_id', Commerce::integration()->getKey())->where('external_ref', 'like', Commerce::DEMO_REF.'%')->get();
        if ($existing->isNotEmpty() && ! $this->option('fresh')) {
            $this->warn('A demonstração já existe. Use --fresh para apagar e criar de novo.');

            return self::FAILURE;
        }
        $whatsapp = preg_replace('/\D/', '', (string) $this->option('whatsapp')) ?: self::NO_WHATSAPP;
        if (! preg_match('/^\d{10,13}$/', $whatsapp)) {
            $this->error('WhatsApp inválido. Use DDD e número, como 35999998888.');

            return self::FAILURE;
        }
        // Conta de gente de verdade nunca vira conta de demonstração (a senha seria trocada).
        $user = User::where('email', $email)->first();
        if ($user && $user->name !== 'Conta de demonstração') {
            $this->error('Este e-mail já é de outra conta. Escolha outro em --email.');

            return self::FAILURE;
        }

        mt_srand(2026);
        $password = $this->option('senha') ?: Str::password(12, symbols: false);
        DB::transaction(function () use ($existing, $email, $password, $whatsapp, $user, $contexts, $opener) {
            $existing->each(fn (Organization $o) => $this->purge($o));
            CityRequest::where('city_slug', Commerce::DEMO_CITY)->delete();
            Courier::where('city_slug', Commerce::DEMO_CITY)->delete();

            $user ??= User::create(['name' => 'Conta de demonstração', 'email' => $email, 'password' => $password]);
            $user->forceFill(['password' => $password, 'email_verified_at' => now()])->save();
            // As outras lojas são de um usuário sem senha conhecida: o login mostra uma loja só, como na vida real.
            $others = User::firstOrCreate(['email' => 'lojas.'.$email], ['name' => 'Conta de demonstração', 'password' => Str::random(40)]);

            foreach (self::STORES as $i => $data) {
                $this->store($opener, $contexts, $i === 0 ? $user : $others, $i, $data, $whatsapp);
            }
            $this->couriers($whatsapp);
            $this->requests($whatsapp);
        });
        if ($existing->isNotEmpty()) {
            $existing->each(fn (Organization $o) => Storage::disk(config('commerce.images_disk'))->deleteDirectory("org/{$o->id}"));
        }

        $this->info('Demonstração pronta.');
        $this->line('Morador: '.route('commerce.city.show', Commerce::DEMO_CITY));
        $this->line('Lojista: '.route('commerce.login'));
        $this->line("E-mail: {$email}");
        $this->line("Senha: {$password}");
        if ($whatsapp === self::NO_WHATSAPP) {
            $this->line('Os botões de WhatsApp usam um número que não existe. Para receber as conversas, use --whatsapp=SEU_NUMERO --fresh.');
        }

        return self::SUCCESS;
    }

    private function store(OpenStore $opener, ContextStore $contexts, User $owner, int $i, array $data, string $whatsapp): void
    {
        [$name, $segment, $color, $online, $neighborhood, $sameDay, $mode, $products] = $data;
        $store = $opener->open($owner, $name, $whatsapp, Commerce::DEMO_REF);
        Subscription::where('organization_id', $store->organization_id)->update(['founder_at' => now()]);
        $everyDay = fn (string $open, string $close) => array_fill(1, 7, ['open' => $open, 'close' => $close]);

        $contexts->run(ExecutionContext::forSystem($store->organization, 'demo'), function () use ($store, $i, $segment, $color, $online, $neighborhood, $sameDay, $mode, $products, $everyDay) {
            $store->update([
                'published_at' => now(), 'mode' => $mode, 'primary_color' => $color, 'about' => 'Loja fictícia de demonstração.',
                'city_status' => 'approved', 'city_slug' => Commerce::DEMO_CITY, 'city_name' => self::CITY_NAME, 'city_state' => 'MG',
                'latitude' => Commerce::DEMO_CENTER[0] + self::PLACES[$i][0], 'longitude' => Commerce::DEMO_CENTER[1] + self::PLACES[$i][1],
                'segment' => $segment, 'online_only' => $online, 'neighborhood' => $neighborhood,
                'same_day' => $sameDay ? ['until' => '20:00', 'days' => range(1, 7)] : null, 'opening_hours' => $everyDay('08:00', '22:00'),
                'pix_key' => 'demonstracao-nao-pague', 'pix_name' => 'DEMONSTRACAO', 'pix_city' => 'EXEMPLO',
                'legal_name' => $store->name.' (exemplo)', 'legal_document' => '00.000.000/0000-00', 'legal_address' => 'Rua Exemplo, 100',
                'delivery' => [
                    'pickup' => ! $online, 'pickup_address' => $online ? null : 'Rua Exemplo, 100', 'local' => true, 'local_min_cents' => 3000,
                    'local_zones' => [['name' => 'Centro', 'fee_cents' => 600], ['name' => 'Zona Sul', 'fee_cents' => 1000], ['name' => 'Zona Leste', 'fee_cents' => 1000], ['name' => 'Zona Oeste', 'fee_cents' => 1200]],
                ],
            ]);
            $this->products($products, $segment === 'calcados');
            $this->orders($i === 0 ? 45 : 4, $i === 0);
        });
    }

    private function products(array $products, bool $shoes): void
    {
        $art = require resource_path('demo/cidade.php');
        $disk = config('commerce.images_disk');
        $n = 0;
        foreach ($products as $name => $cents) {
            $sku = 'EX-'.str_pad((string) ++$n, 2, '0', STR_PAD_LEFT);
            $product = app(CatalogService::class)->create(['name' => $name, 'sku' => $sku, 'price_cents' => $cents, 'cost_cents' => (int) round($cents * 0.5), 'description' => 'Produto fictício, só para demonstração.'], ...($shoes && ! str_starts_with($name, 'Bolsa') ? CatalogService::parseGrid([['name' => 'Tamanho', 'values' => '36, 37, 38, 39, 40']]) : [[], []]));
            foreach ($product->variants()->get() as $variant) {
                app(StockService::class)->receive($variant, 300, 'Estoque inicial (demonstração)');
            }
            [$background, $drawing] = $art[$name];
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="600" viewBox="0 0 200 200"><rect width="200" height="200" fill="'.$background.'"/>'.$drawing.'</svg>';
            $id = strtolower((string) Str::ulid());
            $path = "org/{$product->organization_id}/commerce/products/{$id}.svg";
            Storage::disk($disk)->put($path, $svg, ['visibility' => 'public']);
            $file = File::forceCreate(['id' => $id, 'organization_id' => $product->organization_id, 'owner_type' => 'commerce.product_image', 'disk' => $disk, 'path' => $path, 'mime' => 'image/svg+xml', 'size' => strlen($svg)]);
            ProductImage::create(['product_id' => $product->id, 'file_id' => $file->id, 'position' => 0]);
        }
    }

    /** Pedidos dos últimos 45 dias, criados "no dia deles". Na loja do login, os de hoje ficam para mostrar cada etapa. */
    private function orders(int $count, bool $main): void
    {
        $service = app(OrderService::class);
        $variants = Variant::orderBy('sku')->get()->all();
        $customers = array_map(fn ($name) => Customer::create(['name' => $name.' Exemplo', 'phone' => self::NO_WHATSAPP, 'city' => self::CITY_NAME, 'state' => 'MG']), array_slice(self::PEOPLE, 0, $main ? 14 : 4));
        $now = now();
        $zones = ['Centro' => 600, 'Zona Sul' => 1000, 'Zona Leste' => 1000];
        try {
            for ($n = 0; $n < $count; $n++) {
                // Os três últimos são de hoje: um para confirmar o Pix e dois pagos, para separar e chamar entregador.
                $today = $main && $n >= $count - 3;
                $placedAt = $today ? $now->copy()->subMinutes(20 * ($count - $n)) : $now->copy()->subDays(3 + (int) floor(42 * (1 - $n / $count)))->setTime(mt_rand(11, 22), mt_rand(0, 59));
                Carbon::setTestNow($placedAt);
                $channel = $today || ! $main || $n % 5 < 3 ? 'loja' : ($n % 5 === 3 ? 'whatsapp' : 'balcao');
                $zone = array_rand($zones);
                $customer = $customers[$n % count($customers)];
                $awaiting = $main && $n === $count - 1;
                $order = $service->place([
                    'channel' => $channel, 'source' => $channel === 'loja' && ($today || $n % 5 < 2) ? 'cidade' : null, 'customer_id' => $customer->id,
                    'items' => [['variant' => $variants[array_rand($variants)], 'quantity' => mt_rand(1, 10) > 8 ? 2 : 1]],
                    'paid' => ! $awaiting, 'payment_method' => $channel === 'balcao' ? 'cartao_debito' : 'pix',
                    'shipping_cents' => $channel === 'balcao' ? 0 : $zones[$zone], 'shipping_method' => $channel === 'balcao' ? null : 'local',
                    'shipping_address' => $channel === 'balcao' ? [] : ['name' => $customer->name, 'text' => 'Rua Exemplo, '.mt_rand(10, 900), 'district' => $zone, 'city' => self::CITY_NAME],
                    'placed_at' => $placedAt,
                ]);
                if ($today) {
                    continue;
                }
                $order->update(['status' => 'completed', 'shipped_at' => $placedAt->copy()->addHours(3), 'completed_at' => $placedAt->copy()->addHours(5)]);
                if ($channel === 'loja' && ($n % 3 === 0 || ! $main)) {
                    Carbon::setTestNow($placedAt->copy()->addDay());
                    Review::create(['order_id' => $order->id, 'author' => Review::publicName($customer->name), 'rating' => mt_rand(1, 10) > 3 ? 5 : 4, 'comment' => self::COMMENTS[$n % count(self::COMMENTS)]]);
                }
            }
        } finally {
            Carbon::setTestNow();
        }
        // Um cliente pedindo devolução, para mostrar o aviso no Painel e o passo a passo no pedido.
        if ($main && $recent = Order::where('channel', 'loja')->where('status', 'completed')->latest('completed_at')->first()) {
            app(ReturnService::class)->request($recent, 'arrependimento', 'O tamanho não serviu. Posso levar na loja?', 'pix-de-exemplo@demo.test');
        }
    }

    private function couriers(string $whatsapp): void
    {
        foreach ([
            ['Zé da Moto (exemplo)', 'autonomo', ['moto'], 'Toda a cidade', 'A partir de R$ 8', 'Todo dia, 9h às 21h'],
            ['Agência Rápida (exemplo)', 'empresa', ['moto', 'carro'], 'Toda a cidade e região', 'A partir de R$ 10', 'Seg a sáb, 8h às 20h'],
            ['Fretes União (exemplo)', 'empresa', ['utilitario', 'caminhao'], 'Cidade e região', 'Sob consulta', 'Seg a sáb, 8h às 18h'],
        ] as $n => [$name, $kind, $vehicles, $areas, $price, $hours]) {
            Courier::create([
                'city_slug' => Commerce::DEMO_CITY, 'name' => $name, 'kind' => $kind, 'vehicles' => $vehicles, 'document' => str_pad((string) $n, 11, '0', STR_PAD_LEFT),
                'whatsapp' => $whatsapp, 'areas' => $areas, 'price_note' => $price, 'hours_note' => $hours, 'public' => true, 'status' => 'approved', 'accepted_terms_at' => now(),
            ]);
        }
    }

    private function requests(string $whatsapp): void
    {
        foreach ([['Vestido de festa verde, tamanho 42', 'moda', 'Zona Sul', 'Paula'], ['Tênis infantil número 28', 'infantil', 'Centro', 'Marcos'], ["Lista da reforma do banheiro:\n10 sacos de cimento\n1 lata de tinta branca\n1 torneira", 'ferramentas', 'Zona Oeste', 'Elisa'], ['Panela de barro média', null, 'Zona Leste', 'Hugo']] as [$item, $segment, $neighborhood, $name]) {
            // Prazo longo: a demonstração não pode "vencer" no meio de uma conversa de venda.
            CityRequest::create(['city_slug' => Commerce::DEMO_CITY, 'item' => $item, 'segment' => $segment, 'neighborhood' => $neighborhood, 'name' => $name.' Exemplo', 'whatsapp' => $whatsapp, 'accepted_terms_at' => now(), 'expires_at' => now()->addYear()]);
        }
    }

    /**
     * Apaga uma loja de demonstração e tudo dela (só organização com o prefixo demo-cidade-). Passa pelas tabelas até
     * não sobrar nada: a ordem entre elas depende do que foi usado na demonstração.
     */
    private function purge(Organization $organization): void
    {
        if (! Commerce::isDemo($organization)) {
            throw new \LogicException('Só a demonstração pode ser apagada por este comando.');
        }
        $pending = array_filter(array_column(Schema::getTables(), 'name'), fn (string $t) => Schema::hasColumn($t, 'organization_id'));
        while ($pending) {
            $blocked = [];
            foreach ($pending as $table) {
                try {
                    DB::transaction(fn () => DB::table($table)->where('organization_id', $organization->id)->delete());
                } catch (QueryException $e) {
                    $blocked[] = $table;
                    $last = $e;
                }
            }
            if (count($blocked) === count($pending)) {
                throw $last;
            }
            $pending = $blocked;
        }
        DB::table('organizations')->where('id', $organization->id)->delete();
    }
}
