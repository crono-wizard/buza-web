<?php

namespace App\Console\Commands;

use App\Enums\LoginEvent;
use App\Models\LoginLog;
use App\Services\Auth\LoginRateLimiter;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Removes a login lockout (AUT-02) by IP or by username.
 *
 * Username+IP locks are found through the login log: any active lock was
 * created by failed attempts logged within the lock window.
 */
class UnlockLogin extends Command
{
    protected $signature = 'buza:unlock {target : Dirección IP o nombre de usuario}';

    protected $description = 'Quita el bloqueo de inicio de sesión de una IP o de un usuario';

    public function handle(LoginRateLimiter $limiter): int
    {
        $target = trim((string) $this->argument('target'));

        if ($target === '') {
            $this->error('Indica una IP o un nombre de usuario.');

            return self::FAILURE;
        }

        $removed = filter_var($target, FILTER_VALIDATE_IP)
            ? $this->unlockIp($limiter, $target)
            : $this->unlockUsername($limiter, mb_strtolower($target));

        if ($removed->isEmpty()) {
            $this->info("No había bloqueos activos para {$target}.");

            return self::SUCCESS;
        }

        $this->info('Bloqueos eliminados:');
        $removed->each(fn (string $lock) => $this->line("  - {$lock}"));

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, string>
     */
    private function unlockIp(LoginRateLimiter $limiter, string $ip): Collection
    {
        $removed = collect();

        if ($limiter->clearIp($ip)) {
            $removed->push("IP {$ip}");
        }

        $this->recentAttempts()->where('ip', $ip)->distinct()->pluck('username')
            ->each(function (string $username) use ($limiter, $ip, $removed) {
                if ($limiter->clearUser($username, $ip)) {
                    $removed->push("usuario {$username} desde {$ip}");
                }
            });

        return $removed;
    }

    /**
     * @return Collection<int, string>
     */
    private function unlockUsername(LoginRateLimiter $limiter, string $username): Collection
    {
        return $this->recentAttempts()->where('username', $username)->distinct()->pluck('ip')
            ->filter(fn (string $ip) => $limiter->clearUser($username, $ip))
            ->map(fn (string $ip) => "usuario {$username} desde {$ip}")
            ->values();
    }

    private function recentAttempts()
    {
        $window = LoginRateLimiter::LOCK_SECONDS + LoginRateLimiter::DECAY_SECONDS;

        return LoginLog::query()
            ->whereIn('event', [LoginEvent::Failed, LoginEvent::Locked])
            ->where('created_at', '>=', now()->subSeconds($window));
    }
}
