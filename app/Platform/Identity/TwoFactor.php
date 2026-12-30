<?php

namespace App\Platform\Identity;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Segundo fator da equipe Foxy (console e Foxy Admin). A senha, o Google e o "manter conectado"
 * só abrem a sessão; o painel exige também o código do aplicativo, uma vez por
 * sessão. Sem o celular: código de recuperação (cada um vale uma vez) ou, no
 * servidor, `php artisan foxy:staff-2fa-off EMAIL`.
 */
class TwoFactor
{
    public const SESSION_KEY = 'two_factor_user_id';

    private const MAX_ATTEMPTS = 5;

    private const LOCK_SECONDS = 300;

    public static function required(User $user): bool
    {
        return (bool) config('foxy.staff_two_factor') && $user->isStaff();
    }

    public static function passed(Request $request, User $user): bool
    {
        return (int) $request->session()->get(self::SESSION_KEY) === $user->id;
    }

    public static function markPassed(Request $request, User $user): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $user->id);
    }

    /** Devolve null se o código vale; senão, a mensagem para a tela. */
    public static function check(User $user, string $input, bool $allowRecovery = true): ?string
    {
        $key = 'two-factor:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return 'Muitas tentativas. Espere '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' min e tente de novo.';
        }

        $code = strtoupper((string) preg_replace('/[\s-]+/', '', $input));
        $ok = preg_match('/^\d{6}$/', $code)
            ? self::useAppCode($user, $code)
            : ($allowRecovery && self::useRecoveryCode($user, $code));

        if ($ok) {
            RateLimiter::clear($key);

            return null;
        }

        RateLimiter::hit($key, self::LOCK_SECONDS);

        return 'Código incorreto ou já usado. Espere o próximo código aparecer no aplicativo e tente de novo.';
    }

    /** Cria códigos novos (os antigos deixam de valer) e devolve o texto deles, uma única vez. */
    public static function newRecoveryCodes(User $user): array
    {
        $codes = array_map(fn () => strtoupper(bin2hex(random_bytes(5))), range(1, 8));
        $user->forceFill(['two_factor_recovery_codes' => array_map(fn ($code) => hash('sha256', $code), $codes)])->save();

        return array_map(fn (string $code) => implode('-', str_split($code, 5)), $codes);
    }

    public static function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null, 'two_factor_last_step' => null,
        ])->save();
    }

    private static function useAppCode(User $user, string $code): bool
    {
        $step = $user->two_factor_secret ? Totp::matchingStep($user->two_factor_secret, $code) : null;

        // Cada código vale uma vez: quem o viu na tela não consegue repetir.
        return $step !== null && DB::table('users')->where('id', $user->id)
            ->where(fn ($query) => $query->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->update(['two_factor_last_step' => $step]) === 1;
    }

    private static function useRecoveryCode(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $fresh = User::query()->lockForUpdate()->find($user->id);
            $codes = $fresh?->two_factor_recovery_codes ?? [];
            $left = array_values(array_filter($codes, fn ($hash) => ! hash_equals($hash, hash('sha256', $code))));
            if (count($left) === count($codes)) {
                return false;
            }
            $fresh->forceFill(['two_factor_recovery_codes' => $left])->save();

            return true;
        });
    }
}
