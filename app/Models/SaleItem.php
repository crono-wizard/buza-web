<?php

namespace App\Models;

use App\Enums\ToppingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One ice cream of a sale, with frozen names and prices. Reached through its
 * sale (already branch-checked); branch_id is copied for reports.
 */
class SaleItem extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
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

    /**
     * @return HasMany<SaleItemTopping, $this>
     */
    public function toppings(): HasMany
    {
        return $this->hasMany(SaleItemTopping::class)->orderBy('id');
    }
}
