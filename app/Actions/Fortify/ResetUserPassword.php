<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\Auth\TrustedDevices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/**
 * P-14: an admin resets a forgotten password with the emailed link. Fortify then
 * rotates the remember token and fires PasswordReset (logged as password_reset).
 */
class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    public function __construct(private TrustedDevices $trustedDevices) {}

    /**
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        if (Hash::check($input['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => __('validation.different', [
                    'attribute' => __('validation.attributes.password'),
                    'other' => __('validation.attributes.current_password'),
                ]),
            ]);
        }

        DB::transaction(function () use ($user, $input) {
            // The new password is chosen by the admin: it is not temporary.
            $user->forceFill([
                'password' => Hash::make($input['password']),
                'must_change_password' => false,
            ])->save();

            // Whoever knew the old password loses any open session.
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();

            // P-29: and every trusted device asks for the two-factor code again.
            $this->trustedDevices->revokeAll($user);
        });
    }
}
