<?php

namespace App\Models;

use Database\Factories\TrustedDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A browser trusted for 30 days after a two-factor challenge (AUT-03, P-29).
 * Only the SHA-256 of its cookie token is stored. Managed by App\Services\Auth\TrustedDevices.
 */
class TrustedDevice extends Model
{
    /** @use HasFactory<TrustedDeviceFactory> */
    use HasFactory, MassPrunable;

    protected $fillable = [
        'token_hash',
        'user_agent',
        'ip',
        'last_used_at',
        'expires_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<TrustedDevice>  $query
     */
    #[Scope]
    protected function valid(Builder $query): void
    {
        $query->where('expires_at', '>', now());
    }

    /**
     * Expired devices are purged daily by the scheduler (routes/console.php).
     *
     * @return Builder<TrustedDevice>
     */
    public function prunable(): Builder
    {
        return static::where('expires_at', '<=', now());
    }
}
