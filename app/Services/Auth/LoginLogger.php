<?php

namespace App\Services\Auth;

use App\Enums\LoginEvent;
use App\Models\LoginLog;
use App\Models\User;

/**
 * Writes the login audit log (AUT-10). Never stores passwords or codes.
 */
class LoginLogger
{
    public function record(
        LoginEvent $event,
        ?User $user,
        ?string $username,
        ?string $ip,
        ?string $userAgent,
    ): LoginLog {
        return LoginLog::create([
            'user_id' => $user?->id,
            'username' => $this->truncate($username ?? $user?->username ?? '', 50),
            'event' => $event,
            'ip' => $ip ?? '',
            'user_agent' => $userAgent === null ? null : $this->truncate($userAgent, 255),
        ]);
    }

    private function truncate(string $value, int $length): string
    {
        return mb_substr(trim($value), 0, $length);
    }
}
