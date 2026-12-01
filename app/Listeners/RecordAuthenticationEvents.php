<?php

namespace App\Listeners;

use App\Enums\LoginEvent;
use App\Models\User;
use App\Services\Auth\LoginLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Fortify;

/**
 * Maps authentication events to the login audit log (AUT-10).
 *
 * Methods are not named handle*() so event discovery does not register
 * them a second time; registration happens through subscribe().
 */
class RecordAuthenticationEvents
{
    public function __construct(private LoginLogger $logger) {}

    public function onLogin(Login $event): void
    {
        $user = $this->asUser($event->user);

        if ($user !== null) {
            // Raw update: a login must not touch updated_at.
            User::whereKey($user->id)->toBase()->update(['last_login_at' => now()]);
        }

        $this->record(LoginEvent::Success, $user);
    }

    public function onFailed(Failed $event): void
    {
        $this->record(
            LoginEvent::Failed,
            $this->asUser($event->user),
            $event->credentials[Fortify::username()] ?? null,
        );
    }

    public function onLockout(Lockout $event): void
    {
        $username = $event->request->input(Fortify::username());
        $username = is_string($username) ? mb_strtolower(trim($username)) : null;

        $this->record(
            LoginEvent::Locked,
            $username ? User::where('username', $username)->first() : null,
            $username,
        );
    }

    public function onTwoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->record(LoginEvent::TwoFactorFailed, $this->asUser($event->user));
    }

    public function onLogout(Logout $event): void
    {
        $this->record(LoginEvent::Logout, $this->asUser($event->user));
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        $this->record(LoginEvent::PasswordReset, $this->asUser($event->user));
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'onLogin',
            Failed::class => 'onFailed',
            Lockout::class => 'onLockout',
            TwoFactorAuthenticationFailed::class => 'onTwoFactorFailed',
            Logout::class => 'onLogout',
            PasswordReset::class => 'onPasswordReset',
        ];
    }

    private function record(LoginEvent $event, ?User $user, ?string $username = null): void
    {
        $this->logger->record($event, $user, $username, request()->ip(), request()->userAgent());
    }

    private function asUser(?Authenticatable $user): ?User
    {
        return $user instanceof User ? $user : null;
    }
}
