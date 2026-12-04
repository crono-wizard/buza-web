<?php

namespace App\Models;

use App\Enums\AdjustmentReason;
use App\Enums\CashSessionOrigin;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A cash session (CAJ-01..11). Its totals are the original closing (corte)
 * and never change after closing: later changes are cash_session_adjustments.
 * Relations from a loaded session skip BranchScope: the session itself was
 * already read through it (or explicitly across branches by an admin).
 */
class CashSession extends Model
{
    use BelongsToBranch;

    public const TOTAL_COLUMNS = [
        'gross_total', 'discount_total', 'net_total', 'extras_total', 'cash_total', 'card_total',
        'withdrawals_total', 'expenses_total', 'expected_cash',
    ];

    public const COUNT_COLUMNS = ['sales_count', 'items_count', 'voided_count', 'manual_sales_count'];

    protected $guarded = ['id', 'open_scope_key'];

    protected function casts(): array
    {
        return [
            'origin' => CashSessionOrigin::class,
            'business_date' => 'immutable_date',
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'last_adjusted_at' => 'immutable_datetime',
            'reopened_at' => 'immutable_datetime',
            'opening_float' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'cash_difference' => 'decimal:2',
            'summary' => 'array',
            ...array_fill_keys(self::TOTAL_COLUMNS, 'decimal:2'),
            ...array_fill_keys(self::COUNT_COLUMNS, 'integer'),
        ];
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /** CAJ-09: still open after its business day. */
    public function isStale(): bool
    {
        return $this->isOpen() && $this->business_date->lt(now()->startOfDay());
    }

    /** CAJ-11: the latest adjustment after the current closing, if any. */
    public function currentAdjustment(): ?CashSessionAdjustment
    {
        if ($this->last_adjusted_at === null) {
            return null;
        }

        return $this->adjustments()->where('reason', '<>', AdjustmentReason::Reopened)->latest('id')->first();
    }

    /**
     * @return HasMany<Sale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class)->withoutGlobalScope(BranchScope::class);
    }

    /**
     * @return HasMany<CashMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    /**
     * @return HasMany<CashSessionAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(CashSessionAdjustment::class);
    }

    /**
     * The newest adjustment of a closing (not a reopening). It is the corte in
     * force only while last_adjusted_at is set: a reopening clears it.
     *
     * @return HasOne<CashSessionAdjustment, $this>
     */
    public function latestAdjustment(): HasOne
    {
        return $this->hasOne(CashSessionAdjustment::class)
            ->ofMany(['id' => 'max'], fn ($query) => $query->where('reason', '!=', AdjustmentReason::Reopened));
    }

    /** The corte in force: the latest adjustment if it was adjusted, else the session itself. */
    public function inForce(): self|CashSessionAdjustment
    {
        return $this->last_adjusted_at !== null && $this->latestAdjustment !== null ? $this->latestAdjustment : $this;
    }

    /** Cash difference of the corte in force; null if not counted or open. */
    public function currentCashDifference(): ?string
    {
        return $this->inForce()->cash_difference;
    }

    /**
     * @return HasMany<PrintLog, $this>
     */
    public function printLogs(): HasMany
    {
        return $this->hasMany(PrintLog::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
