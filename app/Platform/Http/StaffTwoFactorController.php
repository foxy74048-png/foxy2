<?php

namespace App\Platform\Http;

use App\Models\User;
use App\Platform\Identity\Totp;
use App\Platform\Identity\TwoFactor;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/** Verificação em duas etapas da equipe Foxy: ligar, digitar o código ao entrar e códigos de recuperação. */
class StaffTwoFactorController
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->staff($request);

        if ($user->hasTwoFactor()) {
            // Os códigos de recuperação só aparecem para quem já digitou o código nesta sessão.
            return TwoFactor::passed($request, $user)
                ? view('console.two-factor', ['mode' => 'enabled', 'codes' => session('recovery_codes'), 'left' => count($user->two_factor_recovery_codes ?? [])])
                : view('console.two-factor', ['mode' => 'challenge']);
        }

        if (blank($user->two_factor_secret)) {
            $user->forceFill(['two_factor_secret' => Totp::generateSecret()])->save();
        }

        return view('console.two-factor', [
            'mode' => 'setup',
            'secret' => trim(chunk_split($user->two_factor_secret, 4, ' ')),
            'qr' => (new QRCode(new QROptions(['outputType' => QROutputInterface::MARKUP_SVG, 'addQuietzone' => true])))
                ->render(Totp::uri($user->two_factor_secret, 'Foxy Admin', $user->email)),
        ]);
    }

    /** O mesmo formulário: liga (primeira vez), entra (sessão nova) ou troca os códigos de recuperação. */
    public function submit(Request $request): RedirectResponse
    {
        $user = $this->staff($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Digite o código.']);
        $enabled = $user->hasTwoFactor();
        $entering = $enabled && ! TwoFactor::passed($request, $user);
        abort_if(blank($user->two_factor_secret), 404);

        if ($error = TwoFactor::check($user, $data['code'], allowRecovery: $entering)) {
            Log::warning('Equipe Foxy: código de verificação errado', ['user_id' => $user->id, 'ip' => $request->ip()]);

            return back()->withErrors(['code' => $error]);
        }

        if ($entering) {
            TwoFactor::markPassed($request, $user);
            Log::notice('Equipe Foxy: entrada com código', ['user_id' => $user->id, 'ip' => $request->ip()]);

            return redirect()->intended(route('admin.dashboard'));
        }

        if (! $enabled) {
            $user->forceFill(['two_factor_confirmed_at' => now()])->save();
            TwoFactor::markPassed($request, $user);
            Log::notice('Equipe Foxy: verificação em duas etapas ligada', ['user_id' => $user->id, 'ip' => $request->ip()]);
        }

        return redirect()->route('staff.two-factor')->with('recovery_codes', TwoFactor::newRecoveryCodes($user));
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user?->isStaff(), 403, 'Acesso só da equipe Foxy.');

        return $user;
    }
}
