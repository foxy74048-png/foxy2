<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\Variant;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Order;
use App\Commerce\Stores\OpenStore;
use App\Commerce\Stores\Store;
use App\Models\User;
use App\Platform\Billing\Subscription;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use App\Platform\Products\ProductAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Commerce da Cidade: catálogo público com as lojas de uma cidade; a loja pede, a Foxy aprova.
 */
class CityCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function url(string $path): string
    {
        return 'http://'.config('foxy.hosts.commerce').$path;
    }

    private function store(string $name, string $product, array $attributes = [], int $stock = 5): Store
    {
        $owner = User::factory()->create();
        $store = app(OpenStore::class)->open($owner, $name, '15988887777');
        $this->inStore($store, function () use ($product, $stock) {
            app(CatalogService::class)->create(['name' => $product, 'price_cents' => 5000, 'sku' => 'SKU'], [], []);
            if ($stock > 0) {
                app(StockService::class)->receive(Variant::sole(), $stock);
            }
        });
        $store->update($attributes + [
            'published_at' => now(), 'city_status' => 'approved', 'city_slug' => 'sorocaba-sp', 'city_name' => 'Sorocaba', 'city_state' => 'SP', 'segment' => 'moda',
            'pix_key' => 'a@b.test', 'pix_name' => 'Ana', 'pix_city' => 'Sorocaba', 'delivery' => ['local' => true, 'local_fee_cents' => 800],
        ]);

        return $store->fresh();
    }

    private function inStore(Store $store, callable $callback): mixed
    {
        return app(ContextStore::class)->run(ExecutionContext::forSystem($store->organization, 'teste'), $callback);
    }

    public function test_mostra_so_lojas_aprovadas_publicadas_e_em_dia_da_cidade(): void
    {
        $this->store('Loja Boa', 'Vestido Azul');
        $this->store('Loja Pet', 'Ração Premium', ['segment' => 'pet', 'online_only' => true, 'neighborhood' => 'Centro']);
        $this->store('Loja Pendente', 'Produto Pendente', ['city_status' => 'pending']);
        $this->store('Loja Fora Do Ar', 'Produto Oculto', ['published_at' => null]);
        $this->store('Loja De Itu', 'Produto De Itu', ['city_slug' => 'itu-sp', 'city_name' => 'Itu']);
        $expired = $this->store('Loja Vencida', 'Produto Vencido');
        Subscription::where('organization_id', $expired->organization_id)->update(['trial_ends_at' => now()->subDay()]);
        $suspended = $this->store('Loja Suspensa', 'Produto Suspenso');
        $suspended->organization->update(['status' => 'suspended']);

        $this->get($this->url('/cidade/sorocaba-sp'))->assertOk()
            ->assertSee('Loja Boa')->assertSee('Vestido Azul')->assertSee('Loja Pet')->assertSee('só online')->assertDontSee('Centro')
            ->assertDontSee('Pendente')->assertDontSee('Oculto')->assertDontSee('De Itu')->assertDontSee('Vencid')->assertDontSee('Suspens');
        $this->get($this->url('/cidade/sorocaba-sp?segmento=pet'))->assertSee('Ração Premium')->assertDontSee('Vestido Azul');
        $this->get($this->url('/cidade'))->assertOk()->assertSee('Sorocaba - SP')->assertSee('2 lojas')->assertSee('Itu - SP');
        $this->get($this->url('/cidade/campinas-sp'))->assertNotFound();
        $this->get($this->url('/cidade/para-lojistas'))->assertOk()->assertSee('só online')->assertSee('por convite');
    }

    public function test_busca_em_todas_as_lojas_e_esconde_o_que_esgotou(): void
    {
        $this->store('Loja A', 'Camiseta Branca');
        $this->store('Loja B', 'Camiseta Preta');
        $this->store('Loja C', 'Camiseta Esgotada', stock: 0);

        $this->get($this->url('/cidade/sorocaba-sp?q=camiseta'))->assertOk()
            ->assertSee('Camiseta Branca')->assertSee('Camiseta Preta')->assertDontSee('Camiseta Esgotada');
        $this->get($this->url('/cidade/sorocaba-sp?q=geladeira'))->assertOk()->assertSee('Nada encontrado');
    }

    public function test_entrega_hoje_respeita_dia_e_horario(): void
    {
        $this->store('Loja Rápida', 'Bolsa', ['same_day' => ['until' => '15:00', 'days' => [1, 2, 3, 4, 5]]]);
        $this->store('Loja Sem Entrega', 'Cinto');

        $this->travelTo(now('America/Sao_Paulo')->setDate(2026, 12, 23)->setTime(14, 0)); // quarta
        $this->get($this->url('/cidade/sorocaba-sp?hoje=1'))->assertSee('Loja Rápida')->assertSee('pedindo até 15:00')->assertDontSee('Loja Sem Entrega');
        $this->travelTo(now('America/Sao_Paulo')->setDate(2026, 12, 23)->setTime(15, 0));
        $this->get($this->url('/cidade/sorocaba-sp?hoje=1'))->assertDontSee('Loja Rápida');
        $this->travelTo(now('America/Sao_Paulo')->setDate(2026, 12, 26)->setTime(10, 0)); // sábado
        $this->get($this->url('/cidade/sorocaba-sp?hoje=1'))->assertDontSee('Loja Rápida');
    }

    public function test_pedido_guarda_que_veio_da_cidade(): void
    {
        Notification::fake();
        $store = $this->store('Loja Boa', 'Vestido Azul');
        $variant = $this->inStore($store, fn () => Variant::sole());
        $buy = function () use ($variant) {
            $this->post($this->url('/loja-boa/carrinho'), ['variant_id' => $variant->id, 'quantity' => 1])->assertSessionHasNoErrors();
            $this->post($this->url('/loja-boa/finalizar'), ['name' => 'Bia', 'phone' => '15977776666', 'delivery' => 'local', 'street' => 'Rua B', 'number' => '2', 'district' => 'Centro', 'city' => 'Sorocaba', 'state' => 'SP'])->assertSessionHasNoErrors();
        };

        $buy();
        $this->get($this->url('/loja-boa?via=cidade'))->assertOk()->assertSee('Lojas de Sorocaba - SP');
        $buy();
        $this->assertSame([null, 'cidade'], $this->inStore($store, fn () => Order::orderBy('number')->pluck('source')->all()));

        // Catálogo pelo WhatsApp: a mensagem conta de onde o cliente veio.
        $store->update(['mode' => 'catalogo']);
        $location = $this->get($this->url("/loja-boa/p/{$variant->product_id}/whatsapp"))->headers->get('Location');
        $this->assertStringContainsString('Commerce da Cidade', rawurldecode($location));
    }

    public function test_loja_pede_admin_aprova_e_troca_de_cidade_volta_para_aprovacao(): void
    {
        $store = $this->store('Loja Nova', 'Vaso', ['city_status' => null, 'city_slug' => null, 'city_name' => null, 'city_state' => null, 'segment' => null]);
        $owner = User::latest('id')->first();
        $base = ['name' => 'Loja Nova', 'whatsapp' => '15988887777', 'mode' => 'catalogo', 'legal_name' => 'Ana Souza ME', 'legal_document' => '12.345.678/0001-90', 'legal_address' => 'Rua A, 1'];
        $city = ['join' => '1', 'name' => 'São Roque', 'state' => 'SP', 'segment' => 'casa', 'online_only' => '1', 'same_day' => '1', 'same_day_until' => '16:00', 'same_day_days' => ['1', '6']];

        $this->actingAs($owner)->post($this->url('/app/loja'), ['legal_name' => '', 'legal_document' => '123'] + $base + ['city' => ['join' => '1']])->assertSessionHasErrors(['city.name', 'city.state', 'city.segment', 'legal_name', 'legal_document']);
        $this->post($this->url('/app/loja'), $base + ['city' => $city])->assertSessionHasNoErrors();
        $store->refresh();
        $this->assertSame(['pending', 'sao-roque-sp'], [$store->city_status, $store->city_slug]);
        $this->assertSame(['until' => '16:00', 'days' => [1, 6]], $store->same_day);
        $this->get($this->url('/app/loja'))->assertOk()->assertSee('Aguardando aprovação');

        $account = ProductAccount::where('external_ref', $store->organization->external_ref)->sole();
        $this->assertSame('cidade', $account->problems[0]['key']);
        $staff = User::factory()->create();
        $staff->forceFill(['is_staff' => true])->save();
        $this->actingAs($staff)->get(route('admin.accounts.show', $account))->assertOk()->assertSee('Aprovar no Commerce da Cidade');
        $this->post(route('admin.accounts.command', $account), ['type' => 'city.refuse'])->assertSessionHasErrors('reason');
        $this->post(route('admin.accounts.command', $account), ['type' => 'city.approve'])->assertSessionHasNoErrors();
        $this->artisan('commerce:comandos')->assertSuccessful();
        $this->assertSame('approved', $store->refresh()->city_status);
        $this->assertSame([], $account->refresh()->problems);
        $this->get($this->url('/cidade/sao-roque-sp'))->assertOk()->assertSee('Loja Nova');

        // Salvar outra coisa mantém a aprovação; trocar de cidade pede de novo; formulário sem a parte da cidade não mexe.
        $this->actingAs($owner)->post($this->url('/app/loja'), $base + ['city' => $city])->assertSessionHasNoErrors();
        $this->post($this->url('/app/loja'), $base)->assertSessionHasNoErrors();
        $this->assertSame('approved', $store->refresh()->city_status);
        $this->post($this->url('/app/loja'), $base + ['city' => ['name' => 'Itu'] + $city])->assertSessionHasNoErrors();
        $this->assertSame('pending', $store->refresh()->city_status);
        $this->post($this->url('/app/loja'), $base + ['city' => ['join' => '0'] + $city])->assertSessionHasNoErrors();
        $this->assertNull($store->refresh()->city_status);
    }

    private function addToCart(Store $store, int $quantity = 1): void
    {
        $variant = $this->inStore($store, fn () => Variant::sole());
        $this->post($this->url("/{$store->slug}/carrinho"), ['variant_id' => $variant->id, 'quantity' => $quantity])->assertSessionHasNoErrors();
    }

    public function test_sacola_faz_um_pedido_por_loja_com_o_pix_de_cada_uma(): void
    {
        Notification::fake();
        $a = $this->store('Loja A', 'Vestido', ['pix_name' => 'Recebe A']);
        $b = $this->store('Loja B', 'Vaso', ['pix_name' => 'Recebe B', 'delivery' => ['pickup' => true, 'local' => true, 'local_zones' => [['name' => 'Centro', 'fee_cents' => 500], ['name' => 'Zona Sul', 'fee_cents' => 1200]]]]);
        $this->get($this->url('/cidade/sorocaba-sp/sacola'))->assertOk()->assertSee('A sacola está vazia');
        $this->addToCart($a);
        $this->addToCart($b, 2);

        $this->get($this->url('/cidade/sorocaba-sp'))->assertSee('Sacola (3)');
        $this->get($this->url('/cidade/sorocaba-sp/sacola'))->assertOk()->assertSee('Vestido')->assertSee('Vaso')->assertSee('Entrega: Zona Sul');
        $buyer = ['name' => 'Bia Lima', 'phone' => '15977776666', 'street' => 'Rua B', 'number' => '2', 'district' => 'Centro', 'city' => 'Sorocaba', 'state' => 'SP'];
        $this->post($this->url('/cidade/sorocaba-sp/sacola'), $buyer + ['delivery' => [$a->id => 'local', $b->id => 'local']])->assertSessionHasErrors('delivery.'.$b->id);
        $this->post($this->url('/cidade/sorocaba-sp/sacola'), $buyer + ['delivery' => [$a->id => 'local', $b->id => 'local-zona-sul']])
            ->assertSessionHasNoErrors()->assertRedirect($this->url('/cidade/sorocaba-sp/pedidos'));

        $orderA = $this->inStore($a, fn () => Order::with('customer')->sole());
        $orderB = $this->inStore($b, fn () => Order::with('customer')->sole());
        $this->assertSame([5000 + 800, 10000 + 1200], [$orderA->total_cents, $orderB->total_cents]);
        // O bairro é o que a pessoa escreveu; a região escolhida (que tem a taxa) fica na observação do pedido.
        $this->assertSame(['cidade', 'local', 'Centro', 'Bia Lima'], [$orderB->source, $orderB->shipping_method, $orderB->shipping_address['district'], $orderB->customer->name]);
        $this->assertStringContainsString('Zona Sul', $orderB->notes);
        $this->assertNotSame($orderA->organization_id, $orderB->organization_id);

        $this->get($this->url('/cidade/sorocaba-sp/pedidos'))->assertOk()->assertSee('Loja A')->assertSee('Loja B')->assertSee('R$ 112,00');
        $urls = collect(session('commerce_city_orders.sorocaba-sp'))->pluck('url', 'store');
        $this->get($urls['Loja B'])->assertOk()->assertSee('RECEBE B')->assertDontSee('RECEBE A');
        $this->get($this->url('/cidade/sorocaba-sp/sacola'))->assertSee('A sacola está vazia');
        $this->flushSession();
        $this->get($this->url('/cidade/sorocaba-sp/pedidos'))->assertRedirect($this->url('/cidade/sorocaba-sp'));
    }

    public function test_navegar_nao_gasta_o_limite_de_fechar_a_compra(): void
    {
        $this->store('Loja A', 'Vestido');
        foreach (range(1, 12) as $i) {
            $this->get($this->url('/cidade/sorocaba-sp'))->assertOk();
        }
        $this->post($this->url('/cidade/sorocaba-sp/sacola'))->assertRedirect();
        $this->post($this->url('/loja-a/finalizar'))->assertSessionHasErrors('name');
        $this->post($this->url('/cidade/entregador'))->assertSessionHasErrors('name');
    }

    public function test_sacola_nao_deixa_pedido_pela_metade(): void
    {
        $a = $this->store('Loja A', 'Vestido');
        $b = $this->store('Loja B', 'Vaso', ['delivery' => ['local' => true, 'local_min_cents' => 20000]]);
        $this->addToCart($a);
        $this->addToCart($b);

        $this->post($this->url('/cidade/sorocaba-sp/sacola'), ['name' => 'Bia', 'phone' => '15977776666', 'street' => 'Rua B', 'number' => '2', 'district' => 'Centro', 'city' => 'Sorocaba', 'state' => 'SP', 'delivery' => [$a->id => 'local', $b->id => 'local']])->assertSessionHasErrors('bag');
        $this->assertSame(0, Order::withoutGlobalScopes()->count());
        // A mesma regra vale na loja própria.
        $this->post($this->url('/loja-b/finalizar'), ['name' => 'Bia', 'phone' => '15977776666', 'street' => 'Rua B', 'number' => '2', 'district' => 'Centro', 'city' => 'Sorocaba', 'state' => 'SP', 'delivery' => 'local'])->assertSessionHasErrors('cart');
    }

    public function test_configura_taxa_por_bairro_horario_e_quem_vende(): void
    {
        $store = $this->store('Loja A', 'Vestido');
        $this->actingAs(User::latest('id')->first());
        $base = ['name' => 'Loja A', 'mode' => 'loja', 'pix_key' => 'a@b.test', 'pix_name' => 'Ana', 'pix_city' => 'Sorocaba', 'legal_name' => 'Ana Souza', 'legal_document' => '123.456.789-00', 'legal_address' => 'Rua A, 1'];
        $delivery = ['local' => '1', 'local_min' => '40,00', 'local_zones' => "Centro, Vila Cruz = 5,00\nZona Sul = 10"];

        $this->post($this->url('/app/loja'), $base + ['delivery' => ['local_zones' => 'Centro 5,00'] + $delivery])->assertSessionHasErrors('delivery.local_zones');
        $this->post($this->url('/app/loja'), $base + ['delivery' => $delivery, 'hours' => [3 => ['open' => '18:00', 'close' => '09:00']]])->assertSessionHasErrors('hours.3.close');
        $this->post($this->url('/app/loja'), $base + ['delivery' => $delivery, 'hours' => [1 => ['open' => '', 'close' => ''], 3 => ['open' => '09:00', 'close' => '18:00']]])->assertSessionHasNoErrors();

        $options = $store->refresh()->deliveryOptions();
        $this->assertSame(['local-centro', 'local-vila-cruz', 'local-zona-sul'], array_keys($options));
        $this->assertSame([1000, 4000], [$options['local-zona-sul']['fee_cents'], $options['local-zona-sul']['min_cents']]);
        $this->get($this->url('/app/loja'))->assertOk()->assertSee("Centro, Vila Cruz = 5,00\nZona Sul = 10,00", false);

        $this->travelTo(now('America/Sao_Paulo')->setDate(2026, 12, 23)->setTime(10, 0));
        $this->get($this->url('/cidade/sorocaba-sp'))->assertSee('Aberta agora');
        $this->travelTo(now('America/Sao_Paulo')->setDate(2026, 12, 23)->setTime(18, 0));
        $this->get($this->url('/cidade/sorocaba-sp'))->assertSee('Fechada agora');
        $this->get($this->url('/loja-a'))->assertSee('123.456.789-00')->assertSee('qua 09:00 às 18:00');
    }

    public function test_so_quem_comprou_avalia_e_a_foxy_decide_a_contestacao(): void
    {
        $store = $this->store('Loja A', 'Vestido');
        $owner = User::latest('id')->first();
        $other = $this->store('Loja B', 'Vaso');
        $otherOwner = User::latest('id')->first();
        $this->addToCart($store);
        $this->post($this->url('/loja-a/finalizar'), ['name' => 'Bia Lima', 'phone' => '15977776666', 'delivery' => 'local', 'street' => 'Rua B', 'number' => '2', 'district' => 'Centro', 'city' => 'Sorocaba', 'state' => 'SP'])->assertSessionHasNoErrors();
        $order = $this->inStore($store, fn () => Order::sole());
        $page = \App\Commerce\Storefront\PlaceOrder::url($store, $order);
        $review = \Illuminate\Support\Facades\URL::signedRoute('commerce.storefront.review', ['slug' => 'loja-a', 'order' => $order->id]);

        $this->get($page)->assertOk()->assertDontSee('Como foi comprar aqui?');
        $this->post($review, ['rating' => 5])->assertNotFound(); // ainda não concluído
        $order->forceFill(['status' => 'completed'])->save();
        $this->post($this->url("/loja-a/pedido/{$order->id}/avaliar"), ['rating' => 5])->assertForbidden(); // sem assinatura
        $this->get($page)->assertSee('Como foi comprar aqui?');
        $this->post($review, ['rating' => 2, 'comment' => 'Demorou <b>muito</b>'])->assertRedirect($page);
        $this->post($review, ['rating' => 4, 'comment' => 'Resolveram rápido'])->assertRedirect($page); // muda a mesma avaliação
        $this->assertSame(1, \App\Commerce\City\Review::withoutGlobalScopes()->count());
        $this->get($this->url('/loja-a'))->assertSee('Resolveram rápido')->assertSee('4,0 de 5')->assertDontSee('Bia Lima');
        $this->get($this->url('/cidade/sorocaba-sp'))->assertSee('Nota 4,0 de 5 (1)');

        $id = \App\Commerce\City\Review::withoutGlobalScopes()->value('id');
        $this->actingAs($otherOwner)->post($this->url("/app/avaliacoes/{$id}/resposta"), ['reply' => 'x'])->assertNotFound(); // outra loja não mexe
        auth()->logout();
        $this->flushSession();
        $this->actingAs($owner)->get($this->url('/app/avaliacoes'))->assertOk()->assertSee('Resolveram rápido');
        $this->post($this->url("/app/avaliacoes/{$id}/resposta"), ['reply' => 'Obrigada!'])->assertSessionHasNoErrors();
        $this->get($this->url('/loja-a'))->assertSee('Obrigada!');
        $this->get($this->url('/app/pedidos/'.$order->id))->assertOk()->assertSee('Pedir avaliação pelo WhatsApp');
        $this->post($this->url("/app/avaliacoes/{$id}/contestar"), ['report_reason' => 'Não é cliente'])->assertSessionHasNoErrors();

        $account = ProductAccount::where('external_ref', $store->organization->external_ref)->sole();
        $staff = User::factory()->create();
        $staff->forceFill(['is_staff' => true])->save();
        $this->actingAs($staff)->get(route('admin.accounts.show', $account))->assertOk()->assertSee('Esconder avaliação')->assertSee('Não é cliente');
        $this->post(route('admin.accounts.command', $account), ['type' => 'city.hide_review', 'review_id' => $id])->assertSessionHasNoErrors();
        $this->artisan('commerce:comandos')->assertSuccessful();
        $this->get($this->url('/loja-a'))->assertDontSee('Resolveram rápido');
        $this->get($this->url('/cidade/sorocaba-sp'))->assertDontSee('Nota 4,0');
        $this->post($review, ['rating' => 1])->assertForbidden();
    }

    public function test_cidade_em_preparacao_mostra_em_breve(): void
    {
        $this->get($this->url('/cidade'))->assertOk()->assertSee('Poços de Caldas - MG')->assertSee('em breve');
        $this->get($this->url('/cidade/pocos-de-caldas-mg'))->assertOk()->assertSee('quero participar');
        $this->get($this->url('/cidade/como-funciona'))->assertOk()->assertSee('7 dias');
        $this->store('Loja Mineira', 'Doce de leite', ['city_slug' => 'pocos-de-caldas-mg', 'city_name' => 'Poços de Caldas', 'city_state' => 'MG']);
        $this->get($this->url('/cidade/pocos-de-caldas-mg'))->assertSee('Loja Mineira')->assertDontSee('em breve');
    }

    public function test_entregador_se_cadastra_foxy_aprova_e_loja_chama(): void
    {
        $form = ['city_slug' => 'pocos-de-caldas-mg', 'kind' => 'autonomo', 'name' => 'Zé da Moto', 'document' => '123.456.789-00', 'whatsapp' => '(35) 98888-7777', 'vehicles' => ['moto'], 'terms' => '1'];
        $this->get($this->url('/cidade/entregador'))->assertOk()->assertSee('Poços de Caldas - MG');
        $this->post($this->url('/cidade/entregador'), ['terms' => '', 'vehicles' => ['foguete']] + $form)->assertSessionHasErrors(['terms', 'vehicles.0']);
        $edit = $this->post($this->url('/cidade/entregador'), $form)->assertSessionHasNoErrors()->headers->get('Location');
        $this->post($this->url('/cidade/entregador'), $form)->assertSessionHasErrors('document');
        $courier = \App\Commerce\City\Courier::sole();
        $this->assertSame(['pending', '12345678900', '35988887777'], [$courier->status, $courier->document, $courier->whatsapp]);
        $this->get($edit)->assertOk()->assertSee('Aguardando aprovação');
        $this->get($this->url('/cidade/entregador/'.$courier->id))->assertForbidden(); // sem assinatura
        $this->post($this->url("/cidade/entregador/{$courier->id}/apagar"))->assertForbidden();

        $store = $this->store('Loja Mineira', 'Sofá', ['city_slug' => 'pocos-de-caldas-mg', 'city_name' => 'Poços de Caldas', 'city_state' => 'MG', 'delivery' => ['local' => true, 'local_zones' => [['name' => 'Centro', 'fee_cents' => 500]]]]);
        $owner = User::latest('id')->first();
        $this->actingAs($owner)->get($this->url('/app/entregadores'))->assertOk()->assertDontSee('Zé da Moto'); // ainda não aprovado
        $this->get(route('admin.couriers'))->assertForbidden();

        $staff = User::factory()->create();
        $staff->forceFill(['is_staff' => true])->save();
        $this->actingAs($staff)->get(route('admin.couriers'))->assertOk()->assertSee('Zé da Moto')->assertSee('Entregadores (1)');
        $this->post(route('admin.couriers.decide', $courier), ['status' => 'refused'])->assertSessionHasErrors('note');
        $this->post(route('admin.couriers.decide', $courier), ['status' => 'approved'])->assertSessionHasNoErrors();

        $this->actingAs($owner)->get($this->url('/app/entregadores?veiculo=moto&o_que=caixa'))->assertSee('Zé da Moto')->assertDontSee('12345678900');
        $this->get($this->url('/app/entregadores?veiculo=caminhao'))->assertDontSee('Zé da Moto');
        $this->get($this->url('/cidade/pocos-de-caldas-mg/entregadores'))->assertOk()->assertDontSee('Zé da Moto'); // não aceitou ficar público

        $this->addToCart($store);
        $this->post($this->url('/loja-mineira/finalizar'), ['name' => 'Bia Lima', 'phone' => '15977776666', 'delivery' => 'local-centro', 'street' => 'Rua Secreta', 'number' => '2', 'district' => 'Centro', 'city' => 'Poços de Caldas', 'state' => 'MG'])->assertSessionHasNoErrors();
        $order = $this->inStore($store, fn () => Order::sole());
        $this->post($this->url("/app/pedidos/{$order->id}/entregador"), ['courier_id' => $courier->id])->assertSessionHasErrors('courier_id'); // não pago
        $order->forceFill(['status' => 'paid'])->save();
        $this->get($this->url('/app/pedidos/'.$order->id))->assertOk()->assertSee('Chamar entregador');
        $location = rawurldecode($this->post($this->url("/app/pedidos/{$order->id}/entregador"), ['courier_id' => $courier->id])->headers->get('Location'));
        $this->assertStringStartsWith('https://wa.me/5535988887777', $location);
        $this->assertStringContainsString('Entrega: Centro', $location);
        $this->assertStringNotContainsString('Rua Secreta', $location);
        $this->assertStringNotContainsString('Bia', $location);
        $this->assertSame('Zé da Moto', $this->inStore($store, fn () => Order::sole()->courier_name));

        // Ficar público não precisa de nova aprovação; trocar de veículo precisa; pausar tira da lista.
        $update = \Illuminate\Support\Facades\URL::signedRoute('commerce.city.courier.update', ['courier' => $courier->id]);
        $this->post($update, ['public' => '1'] + $form)->assertSessionHasNoErrors();
        $this->get($this->url('/cidade/pocos-de-caldas-mg/entregadores'))->assertSee('Zé da Moto');
        $this->post($update, ['public' => '1', 'paused' => '1'] + $form);
        $this->get($this->url('/cidade/pocos-de-caldas-mg/entregadores'))->assertDontSee('Zé da Moto');
        $this->post($update, ['vehicles' => ['moto', 'caminhao']] + $form);
        $this->assertSame('pending', $courier->refresh()->status);
        $this->post(\Illuminate\Support\Facades\URL::signedRoute('commerce.city.courier.destroy', ['courier' => $courier->id]))->assertRedirect();
        $this->assertSame(0, \App\Commerce\City\Courier::count());
        $this->get($this->url('/app/pedidos/'.$order->id))->assertOk()->assertSee('Zé da Moto');
    }

    public function test_dois_cliques_em_finalizar_mostram_o_mesmo_pedido(): void
    {
        $store = $this->store('Loja Boa', 'Vestido', [], 5);
        $this->addToCart($store);
        $form = ['name' => 'Bia', 'phone' => '15977776666', 'delivery' => 'local', 'street' => 'Rua A', 'number' => '2', 'district' => 'Centro', 'city' => 'Sorocaba', 'state' => 'SP'];
        $first = $this->post($this->url('/loja-boa/finalizar'), $form)->headers->get('Location');
        $this->assertSame($first, $this->post($this->url('/loja-boa/finalizar'), $form)->headers->get('Location'));
        $this->assertSame(1, $this->inStore($store, fn () => Order::count()));

        $this->addToCart($store);
        $bag = ['name' => 'Bia', 'phone' => '15977776666', 'street' => 'Rua A', 'number' => '2', 'district' => 'Centro', 'city' => 'Sorocaba', 'state' => 'SP', 'delivery' => [$store->id => 'local']];
        $this->post($this->url('/cidade/sorocaba-sp/sacola'), $bag)->assertRedirect($this->url('/cidade/sorocaba-sp/pedidos'));
        $this->post($this->url('/cidade/sorocaba-sp/sacola'), $bag)->assertRedirect($this->url('/cidade/sorocaba-sp/pedidos'));
        $this->assertSame(2, $this->inStore($store, fn () => Order::count()));
    }
    public function test_loja_fora_da_cidade_nao_ve_contato_de_entregador(): void
    {
        \App\Commerce\City\Courier::create(['city_slug' => 'sorocaba-sp', 'kind' => 'empresa', 'name' => 'Agência Rápida', 'document' => '12345678000190', 'whatsapp' => '15988887777', 'vehicles' => ['moto', 'van'], 'status' => 'approved', 'accepted_terms_at' => now()]);
        $this->store('Loja Pendente', 'Vaso', ['city_status' => 'pending']);
        $this->actingAs(User::latest('id')->first())->get($this->url('/app/entregadores'))->assertOk()->assertDontSee('Agência Rápida')->assertSee('lojas aprovadas');
    }
}
