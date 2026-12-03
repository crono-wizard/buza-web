<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-branch override of the extra price of a topping category (PRE-03).
 */
class BranchToppingCategoryPrice extends Model
{
    protected $fillable = ['branch_id', 'topping_category_id', 'extra_price'];

    protected function casts(): array
    {
        return ['extra_price' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<ToppingCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ToppingCategory::class, 'topping_category_id');
    }
}
