<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Platform\Identity\Totp;
use App\Platform\Identity\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Código do aplicativo para a equipe Foxy abrir o console e o Foxy Admin. */
class StaffTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['foxy.staff_two_factor' => true]);
        $this->freezeTime();
    }

    private function staff(bool $enabled = true): User
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $user->forceFill(['is_staff' => true] + ($enabled ? ['two_factor_secret' => Totp::generateSecret(), 'two_factor_confirmed_at' => now()] : []))->save();

        return $user->fresh();
    }

    private function code(User $user): string
    {
        return Totp::codeAt($user->fresh()->two_factor_secret, Totp::currentStep());
    }

    public function test_codigo_confere_com_o_padrao_rfc_6238(): void
    {
        $this->assertSame('287082', Totp::codeAt('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv(59, 30)));
        $this->assertSame('005924', Totp::codeAt('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv(1234567890, 30)));
    }

    public function test_equipe_liga_na_primeira_vez_e_entra(): void
    {
        $user = $this->staff(false);
        $this->post('/console/login', ['email' => 'ana@example.com', 'password' => 'password']);
        $this->get('/admin')->assertRedirect(route('staff.two-factor'));
        $this->get('/console/verificacao')->assertOk()->assertSee('data:image/svg+xml', false);

        $this->post('/console/verificacao', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->get('/admin')->assertRedirect(route('staff.two-factor'));

        $this->post('/console/verificacao', ['code' => $this->code($user)])->assertSessionHasNoErrors();
        $codes = session('recovery_codes');
        $this->assertCount(8, $codes);
        $this->get('/console/verificacao')->assertOk()->assertSee($codes[0]);
        $this->get('/admin')->assertOk();
        $this->assertStringNotContainsString($user->fresh()->two_factor_secret, DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
    }

    public function test_so_a_senha_nao_abre_o_admin_nem_o_console(): void
    {
        $user = $this->staff();
        $this->actingAs($user);
        $this->get('/admin')->assertRedirect(route('staff.two-factor'));
        $this->get('/console')->assertRedirect(route('staff.two-factor'));
        $this->postJson('/console/assistant/reset')->assertForbidden();

        $code = $this->code($user);
        $this->post('/console/verificacao', ['code' => $code])->assertRedirect();
        $this->get('/admin')->assertOk();
        // O mesmo código não serve de novo.
        $this->assertNotNull(TwoFactor::check($user->fresh(), $code));
    }

    public function test_codigo_de_recuperacao_vale_uma_vez_e_muitos_erros_travam(): void
    {
        $user = $this->staff();
        [$recovery] = TwoFactor::newRecoveryCodes($user);
        $this->actingAs($user)->post('/console/verificacao', ['code' => $recovery])->assertSessionHasNoErrors();
        $this->get('/admin')->assertOk();

        for ($i = 0; $i < 5; $i++) {
            $this->assertNotNull(TwoFactor::check($user->fresh(), $recovery));
        }
        $this->assertStringContainsString('Muitas tentativas', TwoFactor::check($user->fresh(), $this->code($user)));
    }

    public function test_cliente_de_produto_nao_entra_e_comando_de_emergencia_desliga(): void
    {
        $this->actingAs(User::factory()->create())->get('/console/verificacao')->assertForbidden();

        $user = $this->staff();
        $this->artisan('foxy:staff-2fa-off', ['email' => 'ana@example.com'])->assertSuccessful();
        $this->assertFalse($user->fresh()->hasTwoFactor());
    }
}
