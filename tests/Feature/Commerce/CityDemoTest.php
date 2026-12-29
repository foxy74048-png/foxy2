<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\Variant;
use App\Commerce\City\CityRequest;
use App\Commerce\Commerce;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Order;
use App\Commerce\Stores\OpenStore;
use App\Commerce\Stores\Store;
use App\Models\User;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use App\Platform\Products\ProductAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Commerce da Cidade: pedidos dos moradores, busca, guia da loja, cartaz e a cidade de demonstração. */
class CityDemoTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = ['item' => 'Tênis azul 28', 'segment' => 'moda', 'neighborhood' => 'Centro', 'name' => 'Bia Lima', 'whatsapp' => '(15) 97777-6666', 'terms' => '1'];

    private function url(string $path): string
    {
        return 'http://'.config('foxy.hosts.commerce').$path;
    }

    private function store(string $name, array $products, array $attributes = []): Store
    {
        $store = app(OpenStore::class)->open(User::factory()->create(), $name, '15988887777');
        app(ContextStore::class)->run(ExecutionContext::forSystem($store->organization, 'teste'), function () use ($products) {
            foreach ($products as $product => $cents) {
                $sku = 'S'.$cents;
                app(CatalogService::class)->create(['name' => $product, 'price_cents' => $cents, 'sku' => $sku], [], []);
                app(StockService::class)->receive(Variant::where('sku', $sku)->sole(), 5);
            }
        });
        $store->update($attributes + ['published_at' => now(), 'city_status' => 'approved', 'city_slug' => 'sorocaba-sp', 'city_name' => 'Sorocaba', 'city_state' => 'SP', 'segment' => 'moda', 'mode' => 'catalogo']);

        return $store->fresh();
    }

    private function owner(Store $store): User
    {
        return \App\Platform\Memberships\Membership::where('organization_id', $store->organization_id)->sole()->user;
    }

    public function test_morador_pede_lojas_da_cidade_respondem_e_ele_apaga(): void
    {
        $this->post($this->url('/cidade/sorocaba-sp/procuro'), self::FORM)->assertNotFound(); // sem loja para responder
        $store = $this->store('Loja Boa', ['Vestido' => 5000]);
        $other = $this->store('Loja De Itu', ['Bolsa' => 5000], ['city_slug' => 'itu-sp']);
        $pending = $this->store('Loja Pendente', ['Saia' => 5000], ['city_status' => 'pending']);

        $this->get($this->url('/cidade/sorocaba-sp/procuro?item=abajur'))->assertOk()->assertSee('abajur');
        $this->post($this->url('/cidade/sorocaba-sp/procuro'), ['terms' => ''] + self::FORM)->assertSessionHasErrors('terms');
        $manage = $this->post($this->url('/cidade/sorocaba-sp/procuro'), self::FORM)->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($manage)->assertOk()->assertSee('Nenhuma loja respondeu');
        $request = CityRequest::sole();
        $this->get($this->url('/cidade/procura/'.$request->id))->assertForbidden();

        $list = $this->url('/app/estao-procurando');
        $this->actingAs($this->owner($other))->get($list)->assertOk()->assertDontSee('Tênis azul');
        $this->post($list.'/'.$request->id)->assertNotFound();
        $this->actingAs($this->owner($pending))->get($list)->assertDontSee('Tênis azul')->assertSee('lojas aprovadas');
        $this->post($list.'/'.$request->id)->assertForbidden();

        $this->actingAs($this->owner($store))->get($list)->assertSee('Tênis azul 28')->assertSee('Bia')->assertDontSee('Lima')->assertDontSee('97777');
        $this->get($this->url('/app'))->assertSee('1 morador está procurando');
        $link = rawurldecode($this->post($list.'/'.$request->id)->headers->get('Location'));
        $this->assertStringStartsWith('https://wa.me/5515977776666', $link);
        $this->assertStringContainsString('Sou da loja Loja Boa', $link);
        $this->post($list.'/'.$request->id); // de novo não conta duas vezes
        $this->get($list)->assertSee('já chamou');
        $this->get($manage)->assertSee('1 loja abriu conversa');

        $this->get(route('admin.city-requests'))->assertForbidden();
        $staff = User::factory()->create();
        $staff->forceFill(['is_staff' => true])->save();
        $this->actingAs($staff)->get(route('admin.city-requests'))->assertOk()->assertSee('Tênis azul 28');

        $this->post(URL::signedRoute('commerce.city.request.destroy', ['cityRequest' => $request->id]))->assertRedirect();
        $this->assertSame(0, CityRequest::count());
    }

    public function test_pedido_do_morador_tem_limite_vence_e_e_apagado(): void
    {
        $store = $this->store('Loja Boa', ['Vestido' => 5000]);
        foreach (range(1, CityRequest::MAX_OPEN) as $n) {
            CityRequest::create(['city_slug' => 'sorocaba-sp', 'item' => "Coisa $n", 'name' => 'Bia', 'whatsapp' => '15977776666', 'accepted_terms_at' => now(), 'expires_at' => now()->addDays(CityRequest::DAYS)]);
        }
        $this->post($this->url('/cidade/sorocaba-sp/procuro'), self::FORM)->assertSessionHasErrors('item');
        $this->travel(CityRequest::DAYS + 1)->days();
        $this->actingAs($this->owner($store))->get($this->url('/app/estao-procurando'))->assertDontSee('Coisa 1');
        $this->assertSame(0, CityRequest::prune());
        $this->travel(CityRequest::KEEP_DAYS)->days();
        $this->assertSame(CityRequest::MAX_OPEN, CityRequest::prune());
    }

    public function test_busca_acha_sem_acento_filtra_preco_e_ordena(): void
    {
        $this->store('Loja Cara', ['Tênis Azul Corrida' => 30000, 'Meia' => 1500]);
        $this->store('Loja Barata', ['Tênis Verde' => 9000]);
        $city = $this->url('/cidade/sorocaba-sp');
        $this->get($city.'?q=azul+tenis')->assertSee('Tênis Azul Corrida')->assertDontSee('Tênis Verde');
        $this->get($city.'?q=tenis&ordem=preco')->assertSeeInOrder(['Tênis Verde', 'Tênis Azul Corrida']);
        $this->get($city.'?ate=100')->assertSee('Meia')->assertSee('Tênis Verde')->assertDontSee('Tênis Azul');
        $this->get($city.'?q=geladeira')->assertSee('Nada encontrado com esse filtro')->assertSee('item=geladeira', false);
        $this->get($city)->assertSee('entregam na sua casa')->assertSee('Pedir às lojas');
    }

    public function test_guia_mostra_o_que_falta_e_some_do_painel_quando_a_loja_vende(): void
    {
        $store = $this->store('Loja Nova', ['Vestido' => 5000], ['published_at' => null, 'city_status' => null]);
        $this->actingAs($this->owner($store))->get($this->url('/app'))->assertSee('Falta pouco para vender')->assertSee('1 de 1 ainda sem foto');
        $this->get($this->url('/app/loja/cartaz'))->assertOk()->assertSee('ainda não está publicada')->assertSee('data:image/svg+xml', false);
        $store->update(['published_at' => now()]);
        $this->get($this->url('/app'))->assertDontSee('Falta pouco para vender');
        $this->get($this->url('/app/loja'))->assertSee('Falta pouco para vender')->assertSee('Cartaz com QR Code');
        $this->get($this->url('/app/loja/cartaz'))->assertSee('Compre da nossa loja')->assertDontSee('ainda não está publicada');
    }

    public function test_demonstracao_fica_separada_das_lojas_de_verdade_e_se_recria(): void
    {
        Storage::fake(config('commerce.images_disk'));
        Notification::fake();
        $real = $this->store('Loja Real', ['Vestido' => 5000]);
        CityRequest::create(['city_slug' => 'sorocaba-sp', 'item' => 'Coisa real', 'name' => 'Bia', 'whatsapp' => '15977776666', 'accepted_terms_at' => now(), 'expires_at' => now()->addDay()]);
        $accounts = ProductAccount::count();

        $this->artisan('commerce:cidade-demo', ['--senha' => 'senha-teste', '--whatsapp' => '35911112222'])->assertSuccessful();
        $this->artisan('commerce:contas')->assertSuccessful();
        $this->assertSame($accounts, ProductAccount::count()); // não vira cliente nos números da Foxy
        $this->artisan('commerce:cidade-demo')->assertFailed();

        $city = $this->url('/cidade/'.Commerce::DEMO_CITY);
        $this->get($this->url('/cidade'))->assertSee('Sorocaba')->assertDontSee('exemplo');
        $this->get($city)->assertOk()->assertSee('Demonstração.')->assertSee('noindex')->assertSee('Ateliê Flor de Lis')->assertSee('Entrega hoje, pedindo')->assertDontSee('Loja Real');
        $this->get($city.'/entregadores')->assertOk()->assertSee('Zé da Moto');
        $this->get($this->url('/cidade/entregador'))->assertDontSee('exemplo)');
        $this->get($this->url('/cidade/sorocaba-sp'))->assertDontSee('Demonstração.');

        // Compra na demonstração: ninguém recebe e-mail e a página avisa para não pagar.
        $store = Store::withoutGlobalScopes()->where('slug', 'atelie-flor-de-lis')->sole();
        $variant = Variant::withoutGlobalScopes()->where('organization_id', $store->organization_id)->firstOrFail();
        $this->post($this->url('/atelie-flor-de-lis/carrinho'), ['variant_id' => $variant->id])->assertSessionHasNoErrors();
        $order = $this->post($this->url('/atelie-flor-de-lis/finalizar'), ['name' => 'Teste', 'phone' => '35911112222', 'email' => 'a@b.test', 'delivery' => 'local-centro', 'street' => 'Rua Exemplo', 'number' => '1', 'district' => 'Centro', 'city' => 'Poços de Caldas', 'state' => 'MG'])->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($order)->assertOk()->assertSee('Não pague');
        Notification::assertNothingSent();

        $this->post($this->url('/entrar'), ['email' => 'demo.cidade@foxy.net.br', 'password' => 'senha-teste'])->assertSessionHasNoErrors();
        foreach (['/app' => 'Conta de demonstração', '/app/pedidos' => 'Ateliê', '/app/estao-procurando' => 'Vestido de festa', '/app/avaliacoes' => 'Pedi de manhã', '/app/suporte' => 'Suporte'] as $path => $text) {
            $this->get($this->url($path))->assertOk()->assertSee($text);
        }
        $this->post($this->url('/app/suporte'), ['subject' => 'Oi', 'category' => 'duvida', 'message' => 'Teste'])->assertSessionHas('status', 'Conta de demonstração: o chamado não é enviado.');
        $this->post($this->url('/app/loja'), ['name' => 'Ateliê Flor de Lis', 'mode' => 'catalogo', 'whatsapp' => '35911112222'])->assertSessionHasNoErrors();
        $this->assertSame($accounts, ProductAccount::count());

        // Recriar apaga só a demonstração.
        $this->artisan('commerce:cidade-demo', ['--fresh' => true, '--senha' => 'outra'])->assertSuccessful();
        $this->assertSame(8, Store::withoutGlobalScopes()->count());
        $this->assertNotNull($real->fresh());
        $this->assertSame(1, CityRequest::where('city_slug', 'sorocaba-sp')->count());
        $this->assertSame(45 + 6 * 4, Order::withoutGlobalScopes()->count());
    }

    public function test_demonstracao_nao_toma_conta_de_gente_de_verdade(): void
    {
        $user = User::factory()->create(['email' => 'real@exemplo.com']);
        $password = $user->password;
        $this->artisan('commerce:cidade-demo', ['--email' => 'real@exemplo.com'])->assertFailed();
        $this->assertSame($password, $user->fresh()->password);
        $this->assertSame(0, Store::withoutGlobalScopes()->count());
    }
}
