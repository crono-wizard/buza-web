<?php

namespace App\Models;

use App\Enums\LoginEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoginLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Retention period in months (docs/modelo-datos.md). */
    public const RETENTION_MONTHS = 12;

    protected $fillable = [
        'user_id',
        'branch_id',
        'username',
        'event',
        'ip',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'event' => LoginEvent::class,
            'created_at' => 'datetime',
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
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return Builder<LoginLog>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }
}
