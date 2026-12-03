<?php

namespace App\Console\Commands;

use App\Actions\Users\ResetPassword as ResetPasswordAction;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * P-14: there is no password recovery by email. When no other admin can reset a
 * forgotten password, it is reset from the server console (SSH); no HTTP route.
 */
class ResetPassword extends Command
{
    protected $signature = 'buza:reset-password
        {username : Nombre de usuario}';

    protected $description = 'Asigna una contraseña temporal a un usuario y cierra sus sesiones (no cambia la verificación en dos pasos)';

    public const LOG_SOURCE = 'consola: buza:reset-password';

    public const QUESTION = '¿Asignar una contraseña temporal y cerrar sus sesiones?';

    public function handle(ResetPasswordAction $resetPassword): int
    {
        $username = mb_strtolower(trim((string) $this->argument('username')));
        $user = User::where('username', $username)->first();

        if ($user === null) {
            $this->error("No existe el usuario {$username}.");

            return self::FAILURE;
        }

        $this->table(['Usuario', 'Nombre', 'Rol', 'Activo', '2FA'], [[
            $user->username,
            $user->name,
            $user->role->label(),
            $user->is_active ? 'sí' : 'no',
            $user->hasConfirmedTwoFactor() ? 'activa' : ($user->two_factor_secret ? 'sin confirmar' : 'no'),
        ]]);

        if (! $this->confirm(self::QUESTION)) {
            $this->warn('Cancelado. No se cambió nada.');

            return self::FAILURE;
        }

        $password = $resetPassword->handle($user, self::LOG_SOURCE);

        $this->info("Se asignó una contraseña temporal a {$user->username} y se cerraron sus sesiones.");
        $this->line("Contraseña temporal (se muestra una sola vez): {$password}");
        $this->line('Al entrar deberá cambiarla. La verificación en dos pasos no cambia.');

        if (! $user->is_active) {
            $this->warn('El usuario está desactivado: no podrá entrar hasta que un administrador lo active.');
        }

        return self::SUCCESS;
    }
}
