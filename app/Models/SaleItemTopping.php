<?php

namespace App\Models;

use App\Enums\ToppingKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A topping of a line: included (price 0) or extra (charged, P-12).
 */
class SaleItemTopping extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => ToppingKind::class,
            'unit_price' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<ToppingCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ToppingCategory::class, 'topping_category_id');
    }
}
