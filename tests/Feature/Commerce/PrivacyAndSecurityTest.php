<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\Variant;
use App\Commerce\City\Courier;
use App\Commerce\Finance\Receivable;
use App\Commerce\Finance\WhatsAppMessage;
use App\Commerce\Insights\FinanceReport;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Customer;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderService;
use App\Commerce\Privacy\Retention;
use App\Commerce\Returns\OrderReturn;
use App\Commerce\Stores\OpenStore;
use App\Commerce\Stores\Store;
use App\Models\User;
use App\Platform\Context\ContextStore;
use App\Platform\Context\ExecutionContext;
use App\Platform\Memberships\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** LGPD (apagar dados de cliente, prazos, aviso da cidade) e proteção (cabeçalhos, sessões de outros aparelhos). */
class PrivacyAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->owner = User::factory()->create(['email' => 'ana@loja.test', 'password' => 'senha-antiga-1']);
        $this->store = app(OpenStore::class)->open($this->owner, 'Moda da Ana', '11988887777');
    }

    private function url(string $path): string
    {
        return 'http://'.config('foxy.hosts.commerce').$path;
    }

    private function inStore(callable $callback): mixed
    {
        return app(ContextStore::class)->run(ExecutionContext::forUser($this->store->organization, $this->owner->id), $callback);
    }

    private function sale(string $status = 'completed'): Order
    {
        return $this->inStore(function () use ($status) {
            app(CatalogService::class)->create(['name' => 'Camiseta', 'price_cents' => 8000, 'cost_cents' => 3000, 'sku' => 'CAM'], [], []);
            app(StockService::class)->receive($variant = Variant::firstOrFail(), 5);
            $customer = Customer::create(['name' => 'Bia Lima', 'phone' => '11977776666', 'email' => 'bia@cliente.test', 'document' => '52998224725', 'city' => 'Campinas', 'state' => 'SP', 'notes' => 'mora no 12']);
            $order = app(OrderService::class)->place(['channel' => 'loja', 'paid' => true, 'payment_method' => 'pix', 'customer_id' => $customer->id, 'notes' => 'Portão azul',
                'items' => [['variant' => $variant, 'quantity' => 1]]]);
            $order->forceFill(['status' => $status, 'completed_at' => $status === 'completed' ? now() : null, 'shipping_address' => ['street' => 'Rua das Flores']])->save();
            WhatsAppMessage::create(['customer_id' => $customer->id, 'kind' => 'cobranca', 'phone' => '11977776666', 'text' => 'Oi Bia', 'status' => 'enviado']);
            OrderReturn::create(['order_id' => $order->id, 'status' => 'refused', 'origin' => 'buyer', 'kind' => 'defeito', 'reason' => 'Sou a Bia e veio rasgada', 'answer' => 'ok']);

            return $order;
        });
    }

    public function test_apagar_dados_do_cliente_mantem_a_venda_sem_identificar_a_pessoa(): void
    {
        $order = $this->sale();
        $path = "/app/clientes/{$order->customer_id}";
        $revenue = fn () => $this->inStore(fn () => (new FinanceReport(['periodo' => 'mes']))->kpis()['revenue']);
        $before = $revenue();
        $this->assertSame(8000, $before);

        $this->actingAs($this->owner)->get($this->url($path))->assertOk()->assertSee('pediu para apagar os dados');
        $this->post($this->url($path.'/apagar-dados'))->assertSessionHasErrors('confirm');
        $this->post($this->url($path.'/apagar-dados'), ['confirm' => 1])->assertRedirect($this->url('/app/clientes'))->assertSessionHasNoErrors();

        $this->inStore(function () use ($order) {
            $customer = Customer::findOrFail($order->customer_id);
            $this->assertSame('Cliente removido', $customer->name);
            foreach (['email', 'phone', 'document', 'city', 'state', 'notes', 'portal_token'] as $field) {
                $this->assertNull($customer->{$field}, $field);
            }
            $this->assertNull($order->fresh()->shipping_address);
            $this->assertNull($order->fresh()->notes);
            $this->assertNull(OrderReturn::firstOrFail()->reason);
            $this->assertSame(0, WhatsAppMessage::count());
        });
        $this->assertSame($before, $revenue());
        $this->get($this->url('/app/clientes'))->assertOk()->assertDontSee('Bia Lima')->assertDontSee('Cliente removido');
        $this->get($this->url($path))->assertOk()->assertSee('foram apagados')->assertDontSee('Salvar cliente');
        $this->post($this->url($path), ['name' => 'Bia de volta'])->assertNotFound();
    }

    public function test_nao_apaga_com_pedido_ou_conta_em_aberto_nem_de_outra_loja_nem_sem_permissao(): void
    {
        $order = $this->sale('shipped');
        $path = $this->url("/app/clientes/{$order->customer_id}/apagar-dados");
        $this->actingAs($this->owner)->post($path, ['confirm' => 1])->assertSessionHasErrors('erase');

        $this->inStore(function () use ($order) {
            $order->forceFill(['status' => 'completed'])->save();
            Receivable::create(['customer_id' => $order->customer_id, 'description' => 'Fiado', 'amount_cents' => 100, 'due_date' => today(), 'installment' => 1, 'installments' => 1, 'status' => 'aberto']);
        });
        $this->post($path, ['confirm' => 1])->assertSessionHasErrors('erase');
        $this->inStore(fn () => Receivable::query()->update(['status' => 'recebido']));

        $attendant = User::factory()->create();
        Membership::create(['organization_id' => $this->store->organization_id, 'user_id' => $attendant->id, 'role' => 'attendant']);
        $this->flushSession();
        $this->actingAs($attendant)->post($path, ['confirm' => 1])->assertForbidden();

        $other = User::factory()->create();
        app(OpenStore::class)->open($other, 'Outra Loja');
        $this->flushSession();
        $this->actingAs($other)->post($path, ['confirm' => 1])->assertNotFound();
        $this->assertSame('Bia Lima', $this->inStore(fn () => Customer::findOrFail($order->customer_id)->name));
    }

    public function test_loja_sem_assinatura_ainda_consegue_apagar_os_dados(): void
    {
        $order = $this->sale();
        \App\Platform\Billing\Subscription::where('organization_id', $this->store->organization_id)->update(['trial_ends_at' => now()->subDay()]);

        $this->actingAs($this->owner)->post($this->url("/app/clientes/{$order->customer_id}/apagar-dados"), ['confirm' => 1])->assertRedirect($this->url('/app/clientes'))->assertSessionHasNoErrors();
        $this->assertNotNull($this->inStore(fn () => Customer::findOrFail($order->customer_id)->erased_at));
    }

    public function test_limpeza_diaria_apaga_entregador_recusado_e_chave_pix_antiga(): void
    {
        $courier = fn (string $status, string $doc) => Courier::create(['city_slug' => 'pocos-de-caldas-mg', 'kind' => 'autonomo', 'name' => $status, 'document' => $doc, 'whatsapp' => '35999999999', 'vehicles' => ['moto'], 'status' => $status, 'accepted_terms_at' => now()]);
        $courier('refused', '11111111111');
        $courier('approved', '22222222222');
        $order = $this->sale();
        $make = fn (string $status, ?int $days) => $this->inStore(fn () => OrderReturn::create(['order_id' => $order->id, 'status' => $status, 'origin' => 'buyer', 'kind' => 'defeito', 'pix_key' => 'bia@pix.test', 'done_at' => $days === null ? null : now()->subDays($days)])->id);
        [$old, $recent, $waiting] = [$make('done', 40), $make('done', 5), $make('requested', null)];

        $this->assertSame(['requests' => 0, 'couriers' => 0, 'pix' => 1], Retention::run());
        $key = fn (string $id) => OrderReturn::withoutGlobalScopes()->findOrFail($id)->pix_key;
        $this->assertSame([null, 'bia@pix.test', 'bia@pix.test'], [$key($old), $key($recent), $key($waiting)]);

        $this->travel(Retention::REFUSED_COURIER_DAYS + 1)->days();
        $this->assertSame(1, Retention::run()['couriers']);
        $this->assertSame(['approved'], Courier::pluck('name')->all());
    }

    public function test_aviso_de_privacidade_da_cidade_com_o_contato_da_foxy(): void
    {
        config(['commerce.contact_whatsapp' => '35 90000-0000']);
        $this->get($this->url('/cidade/privacidade'))->assertOk()->assertSee('LGPD')->assertSee('https://wa.me/5535900000000', false);
        foreach (['/cidade', '/cidade/entregador', '/cidade/pocos-de-caldas-mg/procuro'] as $page) {
            $response = $this->get($this->url($page));
            if ($response->status() === 200) {
                $response->assertSee('/cidade/privacidade');
            }
        }
        $this->get($this->url('/cidade/entregador'))->assertOk();
    }

    public function test_todos_os_enderecos_tem_cabecalhos_de_protecao(): void
    {
        foreach ([$this->url('/entrar'), 'http://'.config('foxy.hosts.financas').'/entrar', route('login'), $this->url('/pagina-que-nao-existe/x/y')] as $url) {
            $response = $this->get($url);
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Referrer-Policy');
            $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'), $url);
        }
    }

    public function test_trocar_a_senha_derruba_os_outros_aparelhos(): void
    {
        // Outro aparelho entra e navega (a sessão guarda a marca da senha).
        $this->post($this->url('/entrar'), ['email' => 'ana@loja.test', 'password' => 'senha-antiga-1'])->assertRedirect();
        $this->get($this->url('/app'))->assertOk();

        // A senha muda por fora (perfil ou "esqueci a senha" em outro aparelho).
        $this->owner->fresh()->forceFill(['password' => 'senha-nova-22'])->save();
        Auth::forgetGuards();

        $this->get($this->url('/app'))->assertRedirect($this->url('/entrar'));
        $this->assertGuest();
    }

    public function test_quem_troca_a_senha_no_perfil_continua_logado(): void
    {
        $this->post($this->url('/entrar'), ['email' => 'ana@loja.test', 'password' => 'senha-antiga-1'])->assertRedirect();
        $this->get($this->url('/app'))->assertOk();
        $this->post($this->url('/app/perfil/senha'), ['current_password' => 'senha-antiga-1', 'password' => 'senha-nova-22', 'password_confirmation' => 'senha-nova-22'])->assertSessionHasNoErrors();
        Auth::forgetGuards();
        $this->get($this->url('/app'))->assertOk();
    }
}
