<?php

namespace App\Console\Commands;

use App\Actions\Users\ResetTwoFactor as ResetTwoFactorAction;
use App\Actions\Users\SetTemporaryPassword;
use App\Models\User;
use App\Services\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Last-resort recovery when a user lost both the authenticator and the recovery
 * codes (AUT-03). Runs only from the server console (SSH); there is no HTTP route.
 */
class ResetTwoFactor extends Command
{
    protected $signature = 'buza:reset-2fa
        {username : Nombre de usuario}
        {--temp-password : Además asigna una contraseña temporal que debe cambiarse al entrar}';

    protected $description = 'Quita la verificación en dos pasos de un usuario y cierra sus sesiones';

    public const LOG_SOURCE = 'consola: buza:reset-2fa';

    public function handle(ResetTwoFactorAction $resetTwoFactor, SetTemporaryPassword $setTemporaryPassword, Settings $settings): int
    {
        $username = mb_strtolower(trim((string) $this->argument('username')));
        $user = User::where('username', $username)->first();

        if ($user === null) {
            $this->error("No existe el usuario {$username}.");

            return self::FAILURE;
        }

        $withPassword = (bool) $this->option('temp-password');

        if ($user->two_factor_secret === null && ! $withPassword) {
            $this->info("{$user->username} no tiene verificación en dos pasos. No se cambió nada.");

            return self::SUCCESS;
        }

        $this->table(['Usuario', 'Nombre', 'Rol', 'Activo', '2FA'], [[
            $user->username,
            $user->name,
            $user->role->label(),
            $user->is_active ? 'sí' : 'no',
            $user->hasConfirmedTwoFactor() ? 'activa' : ($user->two_factor_secret ? 'sin confirmar' : 'no'),
        ]]);

        $question = $withPassword
            ? '¿Quitar la verificación en dos pasos, asignar una contraseña temporal y cerrar sus sesiones?'
            : '¿Quitar la verificación en dos pasos y cerrar sus sesiones?';

        if (! $this->confirm($question)) {
            $this->warn('Cancelado. No se cambió nada.');

            return self::FAILURE;
        }

        $password = DB::transaction(function () use ($user, $withPassword, $resetTwoFactor, $setTemporaryPassword) {
            $resetTwoFactor->handle($user, self::LOG_SOURCE);

            return $withPassword ? $setTemporaryPassword->handle($user) : null;
        });

        $this->info("Se quitó la verificación en dos pasos de {$user->username} y se cerraron sus sesiones.");

        if ($password !== null) {
            $this->line("Contraseña temporal (se muestra una sola vez): {$password}");
            $this->line('Al entrar deberá cambiarla.');
        }

        // P-44: only when the security setting requires two-factor from admins.
        if ($user->isAdmin() && $settings->requireAdminTwoFactor()) {
            $this->line('Al iniciar sesión deberá configurar la verificación en dos pasos antes de continuar.');
        }

        return self::SUCCESS;
    }
}
