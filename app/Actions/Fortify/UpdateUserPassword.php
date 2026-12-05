<?php

namespace App\Actions\Fortify;

use App\Enums\ActivityAction;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Auth\TrustedDevices;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

class UpdateUserPassword implements UpdatesUserPasswords
{
    use PasswordValidationRules;

    public function __construct(
        private TrustedDevices $trustedDevices,
        private ActivityLogger $activity,
    ) {}

    /**
     * Validate and update the user's password.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        // Default error bag: the change password screen is a single form.
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => [...$this->passwordRules($user->role), 'different:current_password'],
        ])->validate();

        // AUT-08: changing the password fulfils the temporary password requirement.
        $user->forceFill([
            'password' => Hash::make($input['password']),
            'must_change_password' => false,
        ])->save();

        // P-29: a new password requires the two-factor code again on every device.
        $this->trustedDevices->revokeAll($user);

        // BIT-01: the user changed their own password (never the password itself).
        $this->activity->log(ActivityAction::UserPasswordChanged, $user, user: $user);
    }
}
