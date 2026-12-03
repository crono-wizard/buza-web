<?php

namespace App\Console\Commands;

use App\Actions\Fortify\PasswordValidationRules;
use App\Actions\Users\CreateUser;
use App\Enums\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Creates an admin from the server console (first deploy, or when no admin can
 * log in). The password is typed interactively, never passed as an argument,
 * so it does not end up in the shell history. At the first login the admin
 * must set up two-factor authentication (AUT-03).
 */
class CreateAdmin extends Command
{
    use PasswordValidationRules;

    /** Lowercase letters, digits, dot, dash and underscore. */
    public const USERNAME_PATTERN = '/^[a-z0-9._-]{3,50}$/';

    protected $signature = 'buza:create-admin
        {username : Nombre de usuario (minúsculas, números, punto, guion o guion bajo)}
        {--name= : Nombre completo}
        {--email= : Correo (opcional)}';

    protected $description = 'Crea un usuario administrador';

    public function handle(CreateUser $createUser): int
    {
        $input = [
            'username' => mb_strtolower(trim((string) $this->argument('username'))),
            'name' => trim((string) ($this->option('name') ?? $this->ask('Nombre completo'))),
            'email' => $this->optionalEmail(),
        ];

        $validator = Validator::make($input, [
            'username' => ['required', 'regex:'.self::USERNAME_PATTERN, Rule::unique('users', 'username')],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('users', 'email')],
        ]);

        if ($validator->fails()) {
            return $this->failWith($validator->errors()->all());
        }

        $input['password'] = (string) $this->secret('Contraseña (mínimo 10 caracteres)');
        $input['password_confirmation'] = (string) $this->secret('Repite la contraseña');

        $validator = Validator::make($input, ['password' => $this->passwordRules()]);

        if ($validator->fails()) {
            return $this->failWith($validator->errors()->all());
        }

        $user = $createUser->handle($input, Role::Admin, $input['password'], mustChangePassword: false);

        $this->info("Administrador {$user->username} creado.");
        $this->line('Al iniciar sesión deberá configurar la verificación en dos pasos antes de continuar.');

        return self::SUCCESS;
    }

    /** P-30: the email is optional; empty means none. */
    private function optionalEmail(): ?string
    {
        $email = mb_strtolower(trim((string) ($this->option('email') ?? $this->ask('Correo (opcional, Enter para omitir)'))));

        return $email === '' ? null : $email;
    }

    /**
     * @param  list<string>  $errors
     */
    private function failWith(array $errors): int
    {
        $this->error('No se creó el administrador:');

        foreach ($errors as $error) {
            $this->line("  - {$error}");
        }

        return self::FAILURE;
    }
}
