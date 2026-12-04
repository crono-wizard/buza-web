<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-branch override of the price of a fixed-price product (PRE-08), as
 * BranchSizePrice.
 */
class BranchProductPrice extends Model
{
    protected $fillable = ['branch_id', 'product_id', 'price'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
