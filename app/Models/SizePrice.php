<?php

namespace App\Models;

use App\Enums\ToppingMode;
use App\Services\Pricing\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Base price of a size × topping mode (PRE-01). The included toppings are
 * global: branches only override the price (PRE-03).
 */
class SizePrice extends Model
{
    protected $fillable = ['size_id', 'topping_mode', 'price', 'included_toppings'];

    protected function casts(): array
    {
        return [
            'topping_mode' => ToppingMode::class,
            'price' => 'decimal:2',
            'included_toppings' => 'integer',
        ];
    }

    public function money(): Money
    {
        return Money::of($this->price);
    }

    /** "Mediano · Mixto", for the activity log. */
    public function label(): string
    {
        return "{$this->size->name} · {$this->topping_mode->label()}";
    }

    /**
     * @return BelongsTo<Size, $this>
     */
    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }

    /**
     * @return HasMany<BranchSizePrice, $this>
     */
    public function overrides(): HasMany
    {
        return $this->hasMany(BranchSizePrice::class);
    }
}
