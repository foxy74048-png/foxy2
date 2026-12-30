<?php

namespace App\Platform\Console;

use App\Models\User;
use App\Platform\Identity\TwoFactor;
use Illuminate\Console\Command;

/** Saída de emergência: perdeu o celular e os códigos de recuperação. Só quem entra no servidor consegue. */
class DisableStaffTwoFactor extends Command
{
    protected $signature = 'foxy:staff-2fa-off {email}';

    protected $description = 'Desliga a verificação em duas etapas de alguém da equipe Foxy (perdeu o celular)';

    public function handle(): int
    {
        $user = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $this->argument('email'))])->first();
        if (! $user?->hasTwoFactor()) {
            $this->error('Não achei ninguém com esse e-mail e a verificação ligada.');

            return self::FAILURE;
        }

        TwoFactor::disable($user);
        $this->info('Desligada. Ao abrir o console ou o Foxy Admin, o sistema pede para ligar de novo.');

        return self::SUCCESS;
    }
}
