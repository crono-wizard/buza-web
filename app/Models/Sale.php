<?php

namespace App\Models;

use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\PrintType;
use App\Enums\SaleStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Scopes\BranchScope;
use App\Services\Pricing\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A sale with frozen names and prices (POS-07, PRE-06). Never deleted: voided
 * (ANU-01). Amounts are always computed by the server.
 */
class Sale extends Model
{
    use BelongsToBranch;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_manual' => 'boolean',
            'is_legacy' => 'boolean',
            'folio_number' => 'integer',
            'business_date' => 'immutable_date',
            'sold_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'items_count' => 'integer',
            'subtotal' => 'decimal:2',
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'total' => 'decimal:2',
            'payment_method' => PaymentMethod::class,
            'cash_amount' => 'decimal:2',
            'card_amount' => 'decimal:2',
            'cash_received' => 'decimal:2',
            'status' => SaleStatus::class,
        ];
    }

    /** MIG-04, P-45: imported from the legacy system; read only (never voided nor reprinted). */
    public function isLegacy(): bool
    {
        return (bool) $this->is_legacy;
    }

    /**
     * @param  Builder<Sale>  $query
     */
    public function scopeNotLegacy(Builder $query): void
    {
        $query->where('sales.is_legacy', false);
    }

    public function isVoided(): bool
    {
        return $this->status === SaleStatus::Voided;
    }

    /** Change given back for a cash payment, when the received cash was typed. */
    public function change(): ?Money
    {
        return $this->cash_received === null ? null : Money::of($this->cash_received)->minus(Money::of($this->cash_amount));
    }

    /**
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class)->orderBy('line_number');
    }

    /**
     * @return BelongsTo<CashSession, $this>
     */
    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class)->withoutGlobalScope(BranchScope::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PrintLog, $this>
     */
    public function printLogs(): HasMany
    {
        return $this->hasMany(PrintLog::class);
    }

    /** P-48: the copia de caja was already printed or skipped (recorded in print_logs). */
    public function hasCashCopyRecorded(): bool
    {
        return $this->printLogs()->whereIn('type', [PrintType::CashCopy, PrintType::CashCopySkipped])->exists();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
