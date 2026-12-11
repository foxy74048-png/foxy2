<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\Product;
use App\Commerce\Catalog\Variant;
use App\Commerce\Channels\ChannelConnection;
use App\Commerce\Channels\Channels;
use App\Commerce\Channels\FakeConnector;
use App\Commerce\Fiscal\FakeFiscalProvider;
use App\Commerce\Fiscal\FiscalDocument;
use App\Commerce\Fiscal\FiscalProviders;
use App\Commerce\Fiscal\FiscalSettings;
use App\Commerce\Fiscal\FocusNfeProvider;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Customer;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderService;
use App\Commerce\Stores\OpenStore;
use App\Commerce\Stores\Store;
use App\Models\User;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use App\Platform\Memberships\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Emissão de NF-e pelo provedor fiscal (docs/09, seção 14): configuração, o que falta, corpo da nota,
 * processando → autorizada (XML guardado e mandado ao marketplace), recusada, cancelamento e em lote.
 */
class FiscalEmissionTest extends TestCase
{
    use RefreshDatabase;

    private FakeFiscalProvider $provider;

    private FakeConnector $market;

    private User $owner;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        FiscalProviders::fake($this->provider = new FakeFiscalProvider);
        Channels::fake($this->market = new FakeConnector);
        $this->owner = User::factory()->create();
        $this->store = app(OpenStore::class)->open($this->owner, 'Moda da Ana');

        $this->inStore(function () {
            $catalog = app(CatalogService::class);
            $catalog->create(['name' => 'Camiseta', 'price_cents' => 8000, 'sku' => 'CAM', 'specs' => ['ncm' => '61091000']], ['Tamanho'], [['P']]);
            $catalog->create(['name' => 'Boné', 'price_cents' => 5000, 'sku' => 'BONE', 'specs' => ['ncm' => '65050022', 'origin' => '2']], [], []);
            foreach (Variant::all() as $variant) {
                app(StockService::class)->receive($variant, 10);
            }
        });
    }

    protected function tearDown(): void
    {
        FiscalProviders::fake(null);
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

    private function configure(array $extra = []): void
    {
        $this->actingAs($this->owner)->post($this->url('/app/nota-fiscal'), $extra + [
            'provider' => 'focusnfe', 'environment' => 'homologacao', 'token' => 'tok-segredo', 'cnpj' => '12.345.678/0001-99', 'state' => 'sp',
            'csosn' => '102', 'pis_cofins_cst' => '07', 'cfop_inside' => '5102', 'cfop_outside' => '6102', 'nature' => 'Venda de mercadoria', 'send_to_channel' => '1',
        ])->assertSessionHasNoErrors();
    }

    private function order(array $extra = []): Order
    {
        return $this->inStore(fn () => app(OrderService::class)->place($extra + [
            'channel' => 'whatsapp', 'paid' => true, 'discount_cents' => 1000, 'shipping_cents' => 2000,
            'customer_id' => Customer::create(['name' => 'Bia Souza', 'document' => '123.456.789-09', 'email' => 'bia@example.com'])->id,
            'shipping_address' => ['street' => 'Rua A', 'number' => '10', 'district' => 'Centro', 'city' => 'Rio de Janeiro', 'state' => 'RJ', 'zip' => '20000-000'],
            'items' => [
                ['variant' => Variant::where('sku', 'CAM-P')->first(), 'quantity' => 2],
                ['variant' => Variant::where('sku', 'BONE')->first(), 'quantity' => 1],
            ],
        ]));
    }

    public function test_configuracao_guarda_o_token_criptografado_e_nao_mostra(): void
    {
        $this->configure();
        $settings = $this->inStore(fn () => FiscalSettings::sole());
        $this->assertSame('12345678000199', $settings->cnpj);
        $this->assertSame('SP', $settings->state);
        $this->assertSame('tok-segredo', $settings->token);
        $this->assertNotSame('tok-segredo', DB::table('commerce_fiscal_settings')->value('token'));
        $this->get($this->url('/app/nota-fiscal'))->assertOk()->assertDontSee('tok-segredo')->assertSee('Pronto para emitir em Homologação');

        // Salvar sem token mantém o que estava.
        $this->configure(['token' => '', 'environment' => 'producao']);
        $this->assertSame('tok-segredo', $this->inStore(fn () => FiscalSettings::sole())->token);
    }

    public function test_mostra_o_que_falta_e_dados_do_comprador_completam(): void
    {
        $this->configure();
        $this->inStore(fn () => Product::where('name', 'Boné')->first()->update(['specs' => null]));
        $order = $this->order(['customer_id' => null, 'customer' => ['name' => 'Carla'], 'shipping_address' => ['text' => 'Rua X, 1']]);

        $this->get($this->url("/app/pedidos/{$order->id}"))->assertOk()
            ->assertSee('Falta o CPF ou CNPJ do comprador.')->assertSee('falta rua, número, bairro, cidade, UF, CEP')->assertSee('Falta o NCM do produto Boné');
        $this->post($this->url("/app/pedidos/{$order->id}/nota/emitir"))->assertSessionHasErrors('fiscal');

        $this->post($this->url("/app/pedidos/{$order->id}/dados-nota"), ['document' => '123', 'street' => 'R', 'number' => '1', 'district' => 'C', 'city' => 'X', 'state' => 'SP', 'zip' => '1'])
            ->assertSessionHasErrors(['document' => 'CPF tem 11 números e CNPJ tem 14.']);
        $this->post($this->url("/app/pedidos/{$order->id}/dados-nota"), ['document' => '123.456.789-09', 'street' => 'Rua B', 'number' => '5', 'district' => 'Centro', 'city' => 'Santos', 'state' => 'sp', 'zip' => '11000-000'])
            ->assertSessionHasNoErrors();
        $fresh = $this->inStore(fn () => Order::with('customer')->findOrFail($order->id));
        $this->assertSame('12345678909', $fresh->customer->document);
        $this->assertSame('SP', $fresh->shipping_address['state']);
        $this->assertSame('Rua X, 1', $fresh->shipping_address['text']);
    }

    public function test_emite_com_corpo_certo_processa_e_autoriza_guardando_o_xml(): void
    {
        $this->configure();
        $order = $this->order();

        $this->post($this->url("/app/pedidos/{$order->id}/nota/emitir"))->assertSessionHas('status');
        $doc = $this->inStore(fn () => FiscalDocument::sole());
        $this->assertSame('processing', $doc->status);
        $payload = $this->provider->sent[$doc->provider_ref];

        $this->assertSame('12345678000199', $payload['cnpj_emitente']);
        $this->assertSame(2, $payload['local_destino']); // SP → RJ
        $this->assertSame('12345678909', $payload['cpf_destinatario']);
        $this->assertSame('RJ', $payload['uf_destinatario']);
        $this->assertSame('20000000', $payload['cep_destinatario']);
        $this->assertSame('210.00', $payload['valor_produtos']);
        $this->assertSame('10.00', $payload['valor_desconto']);
        $this->assertSame('20.00', $payload['valor_frete']);
        $this->assertSame('220.00', $payload['valor_total']);
        $this->assertSame(0, $payload['modalidade_frete']);
        [$shirt, $cap] = $payload['items'];
        $this->assertSame(['6102', '61091000', 2, '80.00', '160.00', '7.61', '102', 0], [$shirt['cfop'], $shirt['codigo_ncm'], $shirt['quantidade_comercial'], $shirt['valor_unitario_comercial'], $shirt['valor_bruto'], $shirt['valor_desconto'], $shirt['icms_situacao_tributaria'], $shirt['icms_origem']]);
        $this->assertSame(['2.39', 2, 'SEM GTIN'], [$cap['valor_desconto'], $cap['icms_origem'], $cap['codigo_barras_comercial']]); // desconto rateado fecha 10,00

        // Não emite duas vezes enquanto processa.
        $this->post($this->url("/app/pedidos/{$order->id}/nota/emitir"))->assertSessionHasErrors(['fiscal' => 'Este pedido já tem nota.']);

        // O comando de 2 em 2 minutos acha a autorização e guarda o XML.
        $this->provider->statuses[$doc->provider_ref] = $this->provider->authorized($doc->provider_ref, '15');
        $this->artisan('commerce:notas')->assertSuccessful();
        $doc = $this->inStore(fn () => FiscalDocument::sole());
        $this->assertSame(['authorized', '15', '1'], [$doc->status, $doc->number, $doc->series]);
        $this->assertSame(44, strlen($doc->access_key));
        $this->assertNotNull($doc->xml_file_id);
        $this->get($this->url("/app/pedidos/{$order->id}/nota/{$doc->id}/xml"))->assertOk();
        $this->get($this->url("/app/pedidos/{$order->id}"))->assertSee('DANFE (PDF)')->assertSee('Autorizada');
        $this->get($this->url('/app/pedidos?nota=sem'))->assertDontSee('#'.$order->number.'</strong>', false);
    }

    public function test_autorizada_vai_ao_marketplace_e_recusa_do_canal_tenta_de_novo(): void
    {
        $this->configure();
        $this->provider->emitStatus = 'authorized';
        $connection = $this->inStore(fn () => ChannelConnection::create(['channel' => 'mercadolivre', 'external_account_id' => '1', 'access_token' => 't']));
        $this->market->failInvoiceWith = 'Pacote ainda não liberado';
        $order = $this->order(['channel' => 'mercadolivre', 'external_id' => 'ML-77', 'connection_id' => $connection->id]);

        $this->post($this->url("/app/pedidos/{$order->id}/nota/emitir"))->assertSessionHas('status', 'NF-e 15 autorizada.');
        $doc = $this->inStore(fn () => FiscalDocument::sole());
        $this->assertSame('Pacote ainda não liberado', $doc->channel_error);
        $this->assertNull($doc->sent_to_channel_at);

        $this->market->failInvoiceWith = null;
        $this->artisan('commerce:notas')->assertSuccessful();
        $this->assertNotNull($this->inStore(fn () => FiscalDocument::sole())->sent_to_channel_at);
        $this->assertSame('ML-77', $this->market->uploadedInvoices[0]['order']);
        $this->assertStringContainsString('<nfeProc>', $this->market->uploadedInvoices[0]['xml']);
    }

    public function test_recusada_mostra_o_motivo_e_permite_emitir_de_novo_e_cancelar_autorizada(): void
    {
        $this->configure();
        $this->provider->emitStatus = 'error';
        $this->provider->emitMessage = 'Rejeição 778: NCM inexistente';
        $order = $this->order();

        $this->post($this->url("/app/pedidos/{$order->id}/nota/emitir"));
        $this->get($this->url("/app/pedidos/{$order->id}"))->assertSee('Rejeição 778: NCM inexistente')->assertSee('Emitir NF-e (homologação)');

        $this->provider->emitStatus = 'authorized';
        $this->post($this->url("/app/pedidos/{$order->id}/nota/emitir"))->assertSessionHas('status');
        $doc = $this->inStore(fn () => FiscalDocument::where('status', 'authorized')->sole());
        $this->assertStringEndsWith('-2', $doc->provider_ref);

        $this->post($this->url("/app/pedidos/{$order->id}/nota/{$doc->id}/apagar"))->assertSessionHasErrors('fiscal');
        $this->post($this->url("/app/pedidos/{$order->id}/nota/{$doc->id}/cancelar"), ['justification' => 'curto'])->assertSessionHasErrors('justification');
        $this->post($this->url("/app/pedidos/{$order->id}/nota/{$doc->id}/cancelar"), ['justification' => 'Cliente desistiu da compra antes do envio'])->assertSessionHas('status');
        $this->assertSame('canceled', $this->inStore(fn () => $doc->fresh()->status));
        $this->assertSame('Cliente desistiu da compra antes do envio', $this->provider->canceled[$doc->provider_ref]);
    }

    public function test_emitir_em_lote_pela_expedicao_e_permissoes(): void
    {
        $this->configure();
        $ok = $this->order();
        $missing = $this->order(['customer_id' => null, 'customer' => ['name' => 'Sem CPF']]);

        $this->post($this->url('/app/expedicao/notas'), ['ids' => [$ok->id, $missing->id]])
            ->assertSessionHas('status', '1 nota(s) enviada(s) para autorizar.')
            ->assertSessionHasErrors(['fiscal' => "Sem nota: #{$missing->number}: Falta o CPF ou CNPJ do comprador."]);

        $attendant = User::factory()->create();
        Membership::create(['organization_id' => $this->store->organization_id, 'user_id' => $attendant->id, 'role' => 'attendant']);
        $this->actingAs($attendant)->get($this->url('/app/nota-fiscal'))->assertForbidden();
        $doc = $this->inStore(fn () => FiscalDocument::sole());
        $this->actingAs($attendant)->post($this->url("/app/pedidos/{$ok->id}/nota/{$doc->id}/cancelar"), ['justification' => 'Motivo grande o bastante'])->assertForbidden();
    }

    public function test_focus_nfe_traduz_as_respostas_da_api(): void
    {
        Http::fake([
            'homologacao.focusnfe.com.br/v2/nfe?ref=r1' => Http::response(['status' => 'processando_autorizacao', 'ref' => 'r1'], 202),
            'homologacao.focusnfe.com.br/v2/nfe/r1*' => Http::response(['status' => 'autorizado', 'chave_nfe' => 'NFe35261212345678000199550010000000151000000017',
                'numero' => '15', 'serie' => '1', 'caminho_xml_nota_fiscal' => '/arquivos/x.xml', 'caminho_danfe' => '/arquivos/x.pdf', 'mensagem_sefaz' => 'Autorizado']),
            'homologacao.focusnfe.com.br/v2/nfe?ref=r2' => Http::response(['codigo' => 'requisicao_invalida', 'erros' => [['codigo' => 'x', 'mensagem' => 'CEP inválido', 'campo' => 'cep_destinatario']]], 400),
        ]);
        $settings = new FiscalSettings(['environment' => 'homologacao', 'token' => 'TOKEN']);
        $focus = new FocusNfeProvider;

        $this->assertSame('processing', $focus->emit($settings, 'r1', ['a' => 1])['status']);
        $status = $focus->status($settings, 'r1');
        $this->assertSame(['authorized', '35261212345678000199550010000000151000000017', '15', 'https://homologacao.focusnfe.com.br/arquivos/x.pdf'],
            [$status['status'], $status['access_key'], $status['number'], $status['danfe_url']]);
        $this->assertSame(['status' => 'error', 'message' => 'cep_destinatario: CEP inválido'], $focus->emit($settings, 'r2', []));
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Basic '.base64_encode('TOKEN:')));
    }
}
