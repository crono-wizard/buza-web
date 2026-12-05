<?php

namespace App\Models;

use App\Enums\ToppingKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A topping of a line: included (price 0), extra (charged, P-12) or the
 * topping of a standalone topping line (P-47, price = its extra price).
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
     * @return BelongsTo<SaleItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class, 'sale_item_id');
    }

    /**
     * @return BelongsTo<ToppingCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ToppingCategory::class, 'topping_category_id');
    }
}
