<?php

namespace App\Listeners;

use App\Actions\Auth\SelectActiveBranch;
use App\Enums\LoginEvent;
use App\Models\LoginLog;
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

        $log = $this->record(LoginEvent::Success, $user);

        // The branch chosen next is written to this row (AUT-10).
        if (request()->hasSession()) {
            request()->session()->put(SelectActiveBranch::LOGIN_LOG_SESSION_KEY, $log->id);
        }
    }

    public function onFailed(Failed $event): void
    {
        // Fortify's custom authentication callback fires Failed without the user.
        $username = $this->normalize($event->credentials[Fortify::username()] ?? null);

        $this->record(
            LoginEvent::Failed,
            $this->asUser($event->user) ?? $this->findUser($username),
            $username,
        );
    }

    public function onLockout(Lockout $event): void
    {
        $username = $this->normalize($event->request->input(Fortify::username()));

        $this->record(LoginEvent::Locked, $this->findUser($username), $username);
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

    private function record(LoginEvent $event, ?User $user, ?string $username = null): LoginLog
    {
        return $this->logger->record($event, $user, $username, request()->ip(), request()->userAgent());
    }

    private function normalize(mixed $username): ?string
    {
        return is_string($username) ? mb_strtolower(trim($username)) : null;
    }

    private function findUser(?string $username): ?User
    {
        return $username ? User::where('username', $username)->first() : null;
    }

    private function asUser(?Authenticatable $user): ?User
    {
        return $user instanceof User ? $user : null;
    }
}
