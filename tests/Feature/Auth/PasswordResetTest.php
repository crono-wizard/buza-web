<?php

use App\Enums\LoginEvent;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Responses\PasswordResetLinkRequestedResponse;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

/*
 * P-14: password recovery by email, only for active admins, with an answer that
 * never reveals whether the email exists.
 */

beforeEach(function () {
    config(['auth.timebox_duration' => 0]);
    Notification::fake();

    $this->admin = User::factory()->admin()->withTwoFactor()->create([
        'username' => 'duena',
        'email' => 'duena@example.com',
        'password' => 'contrasena-vieja',
    ]);
});

function requestLink(string $email, string $ip = '203.0.113.5')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->from(gestion('/recuperar'))
        ->post(gestion('/recuperar'), ['email' => $email]);
}

function adminToken(User $admin): string
{
    return Password::broker('admins')->createToken($admin);
}

it('shows the recovery screen in Spanish and links to it from the login', function () {
    $this->get(gestion('/login'))->assertSee('href="'.gestion('/recuperar').'"', false);

    $this->get(gestion('/recuperar'))
        ->assertOk()
        ->assertSee('Solo para administradores')
        ->assertSee('name="email"', false);
});

it('emails a reset link to an active admin', function () {
    requestLink('DUENA@example.com')
        ->assertRedirect(gestion('/recuperar'))
        ->assertSessionHas('status', PasswordResetLinkRequestedResponse::MESSAGE);

    Notification::assertSentTo($this->admin, ResetPassword::class, function (ResetPassword $notification) {
        $url = $notification->toMail($this->admin)->actionUrl;

        return str_starts_with($url, gestion('/restablecer/'.$notification->token))
            && str_contains($url, 'email=duena%40example.com');
    });
});

it('answers the same and sends nothing for staff, inactive admins and unknown emails', function (string $email) {
    requestLink($email)
        ->assertRedirect(gestion('/recuperar'))
        ->assertSessionHas('status', PasswordResetLinkRequestedResponse::MESSAGE)
        ->assertSessionHasNoErrors();

    Notification::assertNothingSent();
    expect(DB::table('password_reset_tokens')->where('email', $email)->exists())->toBeFalse();
})->with([
    'staff' => fn () => User::factory()->create(['email' => 'cajero@example.com'])->email,
    'inactive admin' => fn () => User::factory()->admin()->inactive()->create(['email' => 'exadmin@example.com'])->email,
    'unknown email' => 'nadie@example.com',
]);

it('answers the same when the broker throttles a second request', function () {
    requestLink('duena@example.com');
    requestLink('duena@example.com')
        ->assertSessionHas('status', PasswordResetLinkRequestedResponse::MESSAGE)
        ->assertSessionHasNoErrors();

    Notification::assertSentToTimes($this->admin, ResetPassword::class, 1);
});

it('stops sending after too many requests from one IP, with the same answer', function () {
    foreach (range(1, PasswordResetLinkController::MAX_ATTEMPTS) as $attempt) {
        requestLink("nadie{$attempt}@example.com", '198.51.100.20');
    }

    requestLink('duena@example.com', '198.51.100.20')
        ->assertSessionHas('status', PasswordResetLinkRequestedResponse::MESSAGE);
    Notification::assertNothingSent();

    requestLink('duena@example.com', '198.51.100.21');
    Notification::assertSentTo($this->admin, ResetPassword::class);
});

it('shows the reset screen with the email from the link', function () {
    $this->get(gestion('/restablecer/un-token?email=duena%40example.com'))
        ->assertOk()
        ->assertSee('value="un-token"', false)
        ->assertSee('value="duena@example.com"', false);
});

it('resets the password, clears the temporary flag, closes sessions and logs it', function () {
    $this->admin->forceFill(['must_change_password' => true])->save();
    DB::table('sessions')->insert(['id' => 'abierta', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => time()]);

    $this->post(gestion('/restablecer'), [
        'token' => adminToken($this->admin),
        'email' => 'duena@example.com',
        'password' => 'contrasena-nueva',
        'password_confirmation' => 'contrasena-nueva',
    ])->assertRedirect(gestion('/login'))
        ->assertSessionHas('status', 'Tu contraseña se restableció. Ya puedes iniciar sesión.');

    $admin = $this->admin->fresh();
    expect(Hash::check('contrasena-nueva', $admin->password))->toBeTrue()
        ->and($admin->must_change_password)->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $admin->id)->count())->toBe(0)
        ->and(LoginLog::where('event', LoginEvent::PasswordReset)->sole()->user_id)->toBe($admin->id);
    $this->assertGuest();
});

it('still asks for the two-factor code after a reset', function () {
    $this->post(gestion('/restablecer'), [
        'token' => adminToken($this->admin),
        'email' => 'duena@example.com',
        'password' => 'contrasena-nueva',
        'password_confirmation' => 'contrasena-nueva',
    ]);

    $this->post(gestion('/login'), ['username' => 'duena', 'password' => 'contrasena-nueva'])
        ->assertRedirect(gestion('/two-factor-challenge'));
});

it('rejects a reset to the same password', function () {
    $this->from(gestion('/restablecer/x'))->post(gestion('/restablecer'), [
        'token' => adminToken($this->admin),
        'email' => 'duena@example.com',
        'password' => 'contrasena-vieja',
        'password_confirmation' => 'contrasena-vieja',
    ])->assertSessionHasErrors('password');
});

it('rejects an invalid token and a staff email with the same message', function () {
    $staff = User::factory()->create(['email' => 'cajero@example.com']);
    $message = 'El enlace para restablecer la contraseña no es válido o ya venció.';

    $this->from(gestion('/restablecer/x'))->post(gestion('/restablecer'), [
        'token' => 'no-valido',
        'email' => 'duena@example.com',
        'password' => 'contrasena-nueva',
        'password_confirmation' => 'contrasena-nueva',
    ])->assertSessionHasErrors(['email' => $message]);

    // A token created through the default broker is useless for staff.
    $this->from(gestion('/restablecer/x'))->post(gestion('/restablecer'), [
        'token' => Password::broker('users')->createToken($staff),
        'email' => 'cajero@example.com',
        'password' => 'contrasena-nueva',
        'password_confirmation' => 'contrasena-nueva',
    ])->assertSessionHasErrors(['email' => $message]);

    expect(Hash::check('contrasena-nueva', $staff->fresh()->password))->toBeFalse();
});

it('does not allow the recovery screens to a logged in user', function () {
    $this->actingAs($this->admin)->get(gestion('/recuperar'))->assertRedirect();
});
