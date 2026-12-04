<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-branch override of a size × topping mode price (PRE-03).
 */
class BranchSizePrice extends Model
{
    protected $fillable = ['branch_id', 'size_price_id', 'price'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<SizePrice, $this>
     */
    public function sizePrice(): BelongsTo
    {
        return $this->belongsTo(SizePrice::class);
    }
}
