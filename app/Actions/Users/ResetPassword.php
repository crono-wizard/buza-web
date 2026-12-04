<?php

namespace App\Actions\Users;

use App\Enums\ActivityAction;
use App\Enums\LoginEvent;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Auth\LoginLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * P-14: resets a forgotten password (there is no recovery by email). Assigns a
 * temporary password that must be changed at the next login (AUT-08), which
 * also revokes the trusted devices; closes the user's sessions and logs
 * password_reset. Two-factor is left as it is.
 *
 * Used by buza:reset-password and, later, by an admin from the users module.
 * Returns the plain temporary password, to be handed over once.
 */
class ResetPassword
{
    public function __construct(
        private SetTemporaryPassword $setTemporaryPassword,
        private LoginLogger $logger,
        private ActivityLogger $activity,
    ) {}

    public function handle(User $user, string $source, ?string $ip = null): string
    {
        return DB::transaction(function () use ($user, $source, $ip) {
            $password = $this->setTemporaryPassword->handle($user);

            $user->forceFill(['remember_token' => Str::random(60)])->save();

            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();

            $this->logger->record(LoginEvent::PasswordReset, $user, null, $ip, $source);
            $this->activity->log(ActivityAction::UserPasswordReset, $user, ['source' => $source]);

            return $password;
        });
    }
}
