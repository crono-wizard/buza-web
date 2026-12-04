<?php

namespace App\Models;

use App\Enums\CategoryKind;
use App\Enums\ToppingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One line of a sale, with frozen names and prices: an ice cream (kind
 * ice_cream: size, mode, toppings, quantity 1) or a fixed-price product (kind
 * fixed: quantity, no size or toppings, P-42). product_id is kept for a
 * future inventory. Reached through its sale (already branch-checked);
 * branch_id is copied for reports.
 */
class SaleItem extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => CategoryKind::class,
            'category_id' => 'integer',
            'topping_mode' => ToppingMode::class,
            'included_toppings' => 'integer',
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'extras_total' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function isIceCream(): bool
    {
        return $this->kind !== CategoryKind::Fixed;
    }

    /**
     * @return HasMany<SaleItemTopping, $this>
     */
    public function toppings(): HasMany
    {
        return $this->hasMany(SaleItemTopping::class)->orderBy('id');
    }
}
