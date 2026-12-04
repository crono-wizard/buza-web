<?php

namespace App\Models;

use App\Enums\AdjustmentReason;
use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable snapshot of the totals of a session (CAJ-03, CAJ-11): insert only.
 */
class CashSessionAdjustment extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reason' => AdjustmentReason::class,
            'superseded_closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'counted_cash' => 'decimal:2',
            'cash_difference' => 'decimal:2',
            'summary' => 'array',
            ...array_fill_keys(CashSession::TOTAL_COLUMNS, 'decimal:2'),
            ...array_fill_keys(CashSession::COUNT_COLUMNS, 'integer'),
        ];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class)->withoutGlobalScope(BranchScope::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function supersededClosedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'superseded_closed_by');
    }
}
