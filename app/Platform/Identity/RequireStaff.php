<?php

namespace App\Platform\Identity;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Console e Foxy Admin: só a equipe Foxy. Clientes dos produtos também têm login no Core e não entram aqui.
 * A senha sozinha não basta: pede também o código do aplicativo, uma vez por sessão (TwoFactor).
 */
class RequireStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isStaff(), 403, 'Acesso só da equipe Foxy.');

        $user = $request->user();
        if (($user->hasTwoFactor() || TwoFactor::required($user)) && ! TwoFactor::passed($request, $user)) {
            abort_if($request->expectsJson(), 403, 'Digite o código de verificação para continuar.');

            return redirect()->guest(route('staff.two-factor'));
        }

        return $next($request);
    }
}
