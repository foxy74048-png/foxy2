<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\Category;
use App\Commerce\Catalog\Product;
use App\Commerce\City\Place;
use App\Commerce\City\SearchText;
use App\Commerce\Commerce;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Order;
use App\Commerce\Stores\OpenStore;
use App\Commerce\Stores\Store;
use App\Models\User;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Commerce da Cidade: perto de mim, busca do jeito que a pessoa escreve, sacola única e cadastro pelo celular. */
class CityNearbyTest extends TestCase
{
    use RefreshDatabase;

    private const POCOS = 'pocos-de-caldas-mg';

    private const HERE = ['lat' => -21.788, 'lng' => -46.561];

    /** @param array<string, int> $products nome => preço em centavos */
    private function shop(string $name, string $segment, array $products, ?float $north = 0.0, array $extra = [], array $grid = []): Store
    {
        $store = app(OpenStore::class)->open(User::factory()->create(), $name, '35999990000');
        $this->in($store, function () use ($store, $name, $segment, $products, $north, $extra, $grid) {
            $store->update($extra + [
                'published_at' => now(), 'city_status' => 'approved', 'city_slug' => self::POCOS, 'city_name' => 'Poços de Caldas', 'city_state' => 'MG', 'segment' => $segment,
                'latitude' => $north === null ? null : self::HERE['lat'] + $north / 111, 'longitude' => $north === null ? null : self::HERE['lng'],
                'pix_key' => 'loja@example.com', 'pix_name' => 'LOJA', 'pix_city' => 'POCOS', 'legal_name' => $name, 'legal_document' => '00.000.000/0001-00', 'legal_address' => 'Rua A, 1',
                'delivery' => ['pickup' => true, 'pickup_address' => 'Rua A, 1'],
            ]);
            foreach ($products as $product => $cents) {
                $created = app(CatalogService::class)->create(['name' => $product, 'price_cents' => $cents], ...($grid ?: [[], []]));
                $created->variants()->get()->each(fn ($v) => app(StockService::class)->receive($v, 5, 'teste'));
            }
        });

        return $store->fresh();
    }

    private function in(Store $store, callable $callback): mixed
    {
        return app(ContextStore::class)->run(ExecutionContext::forSystem($store->organization, 'test'), $callback);
    }

    private function city(array $query = [], string $city = self::POCOS)
    {
        return $this->get(route('commerce.city.show', [$city] + $query))->assertOk();
    }

    public function test_perto_de_mim_mostra_so_as_lojas_do_raio_da_mais_perto_para_a_mais_longe(): void
    {
        $this->shop('Loja Longe', 'casa', ['Vaso longe' => 1000], 9);
        $this->shop('Loja Perto', 'casa', ['Vaso perto' => 1000], 0.5);
        $this->shop('Loja Media', 'casa', ['Vaso medio' => 1000], 3);
        $this->shop('Loja Sem Lugar', 'casa', ['Vaso sem lugar' => 1000], null);
        $this->shop('Loja Vizinha', 'casa', ['Vaso vizinho' => 1000], 4, ['city_slug' => 'aguas-da-prata-sp', 'city_name' => 'Águas da Prata', 'city_state' => 'SP']);

        $this->city()->assertSee('Loja Longe')->assertSee('Loja Sem Lugar')->assertDontSee('Loja Vizinha');

        $this->post(route('commerce.city.place'), self::HERE + ['city' => self::POCOS])->assertRedirect(route('commerce.city.show', self::POCOS));
        $this->city()->assertSeeInOrder(['Loja Perto', 'a menos de 1 km', 'Loja Media', 'a 3,0 km', 'Loja Vizinha', 'Águas da Prata'])
            ->assertDontSee('Loja Longe')->assertDontSee('Loja Sem Lugar')->assertSee('1 loja de Poços de Caldas - MG ainda não marcou');
        $this->city(['q' => 'vaso'])->assertSeeInOrder(['Vaso perto', 'Vaso medio', 'Vaso vizinho'])->assertDontSee('Vaso longe');

        // Aumentar o raio usa o lugar já informado; esquecer volta para a cidade toda.
        $this->post(route('commerce.city.place'), ['km' => 10, 'city' => self::POCOS]);
        $this->city()->assertSee('Loja Longe');
        $this->from(route('commerce.city.show', self::POCOS))->post(route('commerce.city.place.forget'))->assertRedirect();
        $this->city()->assertSee('Loja Sem Lugar')->assertDontSee('Loja Vizinha');
    }

    public function test_lugar_do_morador_fica_so_na_sessao_arredondado_e_coordenada_estranha_e_recusada(): void
    {
        $this->shop('Loja', 'casa', ['Vaso' => 1000]);
        $response = $this->post(route('commerce.city.place'), ['lat' => -21.7881234, 'lng' => -46.5619876])->assertRedirect(route('commerce.city.show', self::POCOS));
        $response->assertSessionHas('commerce_place', ['lat' => -21.788, 'lng' => -46.562, 'km' => 5]);
        $this->assertStringNotContainsString('21.78', $response->headers->get('Location'));

        $this->post(route('commerce.city.place'), ['lat' => 48.85, 'lng' => 2.35])->assertSessionHasErrors(['lat', 'lng']);
        $this->post(route('commerce.city.place'), ['lat' => -21.7])->assertSessionHasErrors('lng');
        $this->post(route('commerce.city.place'), ['km' => 999])->assertSessionHasErrors('km');
        // Longe de tudo: não finge que tem loja.
        $this->post(route('commerce.city.place'), ['lat' => -3.1, 'lng' => -60.0])->assertRedirect(route('commerce.city.index'))->assertSessionMissing('commerce_place');
        $this->get(route('commerce.city.index'))->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_quem_vende_de_casa_nao_tem_a_distancia_mostrada_e_a_demonstracao_nao_se_mistura(): void
    {
        $this->shop('Loja De Casa', 'casa', ['Vaso' => 1000], 1, ['online_only' => true]);
        $this->shop('Loja Exemplo', 'casa', ['Vaso exemplo' => 1000], 0, ['city_slug' => Commerce::DEMO_CITY]);
        $this->post(route('commerce.city.place'), self::HERE + ['city' => self::POCOS]);
        $this->city()->assertSee('perto de você')->assertDontSee('a 1,0 km')->assertDontSee('Loja Exemplo');

        // Na demonstração o lugar é o centro da cidade de exemplo, sem pedir a localização.
        $this->post(route('commerce.city.place'), ['city' => Commerce::DEMO_CITY])->assertRedirect(route('commerce.city.show', Commerce::DEMO_CITY));
        $this->city([], Commerce::DEMO_CITY)->assertSee('Loja Exemplo')->assertDontSee('Loja De Casa');
    }

    public function test_busca_entende_tipo_de_loja_plural_acento_e_tamanho(): void
    {
        $this->shop('Passo', 'calcados', ['Tênis casual' => 9000], 0, [], CatalogService::parseGrid([['name' => 'Tamanho', 'values' => '37, 38']]));
        $this->shop('Obra Boa', 'ferramentas', ['Cimento 50 kg' => 4000, 'Botões de pressão' => 500]);
        $this->shop('Papel', 'presentes', ['Cartões de visita' => 2000]);

        $this->city(['q' => 'sapatos'])->assertSee('Tênis casual')->assertSee('Passo')->assertDontSee('Cimento 50 kg');
        $this->city(['q' => 'material de construção'])->assertSee('Cimento 50 kg')->assertSee('Obra Boa')->assertDontSee('Tênis casual');
        $this->city(['q' => 'sapato 38'])->assertSee('Tênis casual')->assertSee('tam=38');
        $shoe = Product::withoutGlobalScopes()->where('name', 'Tênis casual')->sole();
        $size38 = $shoe->variants()->withoutGlobalScopes()->get()->first(fn ($v) => in_array('38', $v->options, true));
        $this->get(route('commerce.storefront.product', [Store::withoutGlobalScopes()->where('organization_id', $shoe->organization_id)->value('slug'), $shoe->id, 'via' => 'cidade', 'tam' => 38]))
            ->assertOk()->assertSee('value="'.$size38->id.'"  selected', false);
        $this->city(['q' => 'sapato 44'])->assertDontSee('Tênis casual');
        $this->city(['q' => 'cartão'])->assertSee('Cartões de visita');
        $this->city(['q' => 'botao'])->assertSee('Botões de pressão');
        // Ninguém cadastrou, mas a loja de construção costuma ter.
        $this->city(['q' => 'furadeira'])->assertSee('estas lojas podem ter')->assertSee('Perguntar para Obra Boa')->assertDontSee('Perguntar para Passo');
        $this->city(['q' => '%%%'])->assertOk();
        $this->assertSame(['flor', 'material', 'botao', 'lapi'], SearchText::words('flores de materiais, botões e lápis'));
    }

    public function test_renomear_produto_ou_categoria_atualiza_a_busca(): void
    {
        $store = $this->shop('Loja', 'casa', ['Item um' => 1000]);
        $this->in($store, function () {
            $category = Category::create(['name' => 'Cozinha']);
            $product = Product::sole();
            $product->update(['category_id' => $category->id]);
            $this->assertStringContainsString('cozinha', $product->fresh()->search_text);
            $category->update(['name' => 'Panelas']);
            $this->assertStringContainsString('panela', $product->fresh()->search_text);
            $product->fresh()->update(['name' => 'Caçarola']);
        });
        $this->city(['q' => 'cacarolas'])->assertSee('Caçarola');
        $this->city(['q' => 'panela'])->assertSee('Caçarola');
    }

    public function test_numero_de_consultas_nao_cresce_com_o_numero_de_lojas(): void
    {
        $count = function (array $query) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->city($query);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->shop('Loja 1', 'casa', ['Vaso 1' => 1000, 'Prato 1' => 900]);
        $this->shop('Loja 2', 'casa', ['Vaso 2' => 1000]);
        $this->post(route('commerce.city.place'), self::HERE + ['city' => self::POCOS]);
        [$home, $search] = [$count([]), $count(['q' => 'vaso'])];
        foreach (range(3, 9) as $n) {
            $this->shop("Loja {$n}", 'casa', ["Vaso {$n}" => 1000, "Prato {$n}" => 900]);
        }
        $this->assertSame($home, $count([]));
        $this->assertSame($search, $count(['q' => 'vaso']));
        $this->assertLessThan(30, $home);
    }

    public function test_sacola_unica_junta_a_cidade_vizinha_muda_quantidade_e_lembra_os_dados(): void
    {
        $here = $this->shop('Loja Daqui', 'casa', ['Vaso' => 1000]);
        $near = $this->shop('Loja Vizinha', 'casa', ['Prato' => 2000], 4, ['city_slug' => 'aguas-da-prata-sp', 'city_name' => 'Águas da Prata', 'city_state' => 'SP']);
        $this->post(route('commerce.city.place'), self::HERE + ['city' => self::POCOS]);
        $this->city();
        $bag = route('commerce.city.bag', self::POCOS);
        $ids = [];
        foreach ([$here, $near] as $store) {
            $variant = $this->in($store, fn () => Product::sole()->variants()->sole());
            $ids[$store->id] = $variant->id;
            $this->get(route('commerce.storefront.product', [$store->slug, $variant->product_id, 'via' => 'cidade']))->assertOk();
            $this->post(route('commerce.storefront.cart.add', $store->slug), ['variant_id' => $variant->id])->assertRedirect($bag);
        }
        $this->get($bag)->assertOk()->assertSee('Loja Daqui')->assertSee('Loja Vizinha')->assertSee('Águas da Prata');
        $this->city()->assertSee('Sacola (2)');

        $this->post(route('commerce.city.bag.update', self::POCOS), ['items' => [$ids[$here->id] => 3, 'inventado' => 9], 'name' => 'Ana'])->assertRedirect($bag);
        $this->get($bag)->assertSee('R$ 30,00')->assertSee('value="Ana"', false);

        $buyer = ['name' => 'Ana Souza', 'phone' => '35999998888', 'delivery' => [$here->id => 'pickup', $near->id => 'pickup']];
        // Mudou a quantidade e já finalizou: mostra o novo total antes de virar pedido.
        $this->post(route('commerce.city.bag.place', self::POCOS), $buyer + ['items' => [$ids[$here->id] => 2]])->assertRedirect($bag);
        $this->assertSame(0, Order::withoutGlobalScopes()->count());
        $this->post(route('commerce.city.bag.place', self::POCOS), $buyer + ['items' => [$ids[$here->id] => 2]])->assertRedirect(route('commerce.city.orders', self::POCOS));
        $this->assertSame([2000, 2000], Order::withoutGlobalScopes()->pluck('total_cents')->all());

        $this->post(route('commerce.storefront.cart.add', $here->slug), ['variant_id' => $ids[$here->id]]);
        $this->get($bag)->assertSee('value="Ana Souza"', false);
        $this->post(route('commerce.city.bag.update', self::POCOS), ['remove' => $ids[$here->id]]);
        $this->get($bag)->assertSee('A sacola está vazia');
    }

    public function test_lista_de_compras_vai_inteira_para_as_lojas(): void
    {
        $this->shop('Obra Boa', 'ferramentas', ['Cimento' => 4000]);
        $list = "10 sacos de cimento\n2 latas de tinta branca\n".str_repeat('parafuso ', 60);
        $this->post(route('commerce.city.request.store', self::POCOS), ['item' => $list, 'name' => 'Ana', 'whatsapp' => '35999998888', 'terms' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commerce_city_requests', ['item' => trim($list)]);
        $this->post(route('commerce.city.request.store', self::POCOS), ['item' => str_repeat('a', 1001), 'name' => 'Ana', 'whatsapp' => '35999998888', 'terms' => 1])->assertSessionHasErrors('item');
    }

    public function test_cadastro_rapido_pelo_celular(): void
    {
        Storage::fake(config('commerce.images_disk'));
        $store = $this->shop('Passo', 'calcados', []);
        $this->actingAs(User::findOrFail(DB::table('memberships')->where('organization_id', $store->organization_id)->value('user_id')));
        $this->get(route('commerce.products.phone'))->assertOk()->assertSee('Salvar e cadastrar outro');
        // 1x1 px: o PHP local não tem GD para gerar imagem de teste.
        $photo = UploadedFile::fake()->createWithContent('foto.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $this->post(route('commerce.products.phone.store'), ['photo' => $photo, 'name' => 'Tênis branco', 'price' => '149,90', 'quantity' => 2, 'sizes' => '37, 38'])
            ->assertSessionHasNoErrors()->assertRedirect(route('commerce.products.phone'));
        $this->in($store, function () {
            $product = Product::with('variants', 'images')->sole();
            $this->assertSame([14990, 14990], $product->variants->pluck('price_cents')->all());
            $this->assertCount(1, $product->images);
            $this->assertSame([2, 2], array_values(app(StockService::class)->availability($product->variants)));
        });
        $this->city(['q' => 'tenis 38'])->assertSee('Tênis branco');

        $this->post(route('commerce.products.phone.store'), ['name' => 'Sem preço', 'price' => 'abc', 'quantity' => 1])->assertSessionHasErrors('price');
        // Arquivo de verdade no disco: o conteúdo é conferido, não só o nome.
        $fake = tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($fake, '<?php echo 1;');
        $this->post(route('commerce.products.phone.store'), ['photo' => new UploadedFile($fake, 'x.png', 'image/png', null, true), 'name' => 'Golpe', 'price' => '10', 'quantity' => 1])->assertSessionHasErrors('photo');
        $this->in($store, fn () => $this->assertSame(1, Product::count()));
    }

    public function test_loja_nova_tem_menu_simples_e_pode_trocar(): void
    {
        $store = $this->shop('Loja', 'casa', []);
        $this->actingAs(User::findOrFail(DB::table('memberships')->where('organization_id', $store->organization_id)->value('user_id')));
        $this->get(route('commerce.dashboard'))->assertOk()->assertSee('Mais opções')->assertSee('Mostrar o menu completo')->assertSee('Marketplaces');
        $this->post(route('commerce.store.menu'), ['simple' => 0])->assertRedirect();
        $this->get(route('commerce.dashboard'))->assertDontSee('Mais opções')->assertSee('Usar o menu simples')->assertSee('Marketplaces');
    }

    public function test_lugar_da_loja_aceita_coordenadas_e_link_do_mapa(): void
    {
        $this->assertSame([-21.7878, -46.5613], Place::parse('-21.7878, -46.5613'));
        $this->assertSame([-21.7878, -46.5613], Place::parse('https://www.google.com/maps/place/Loja/@-21.7878,-46.5613,17z/data=!3m1'));
        $this->assertNull(Place::parse('Rua das Flores, 100'));
        $this->assertNull(Place::parse('48.8566, 2.3522'));
    }
}
