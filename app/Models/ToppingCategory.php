<?php

namespace App\Models;

use App\Services\Pricing\Money;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Fixed topping categories (CAT-04): Endulzados (sweet) and Sanísimos (healthy),
 * created by ToppingCategorySeeder. Only the name and the base extra price
 * (PRE-02) are editable.
 */
class ToppingCategory extends Model
{
    public const SWEET = 'sweet';

    public const HEALTHY = 'healthy';

    protected $fillable = ['name', 'extra_price'];

    protected function casts(): array
    {
        return [
            'extra_price' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    public function money(): Money
    {
        return Money::of($this->extra_price);
    }

    /** "extra endulzado" / "extra sanísimo": one extra of this category (P-47 ticket and reports). */
    public function extraLabel(): string
    {
        return 'extra '.preg_replace('/s$/u', '', mb_strtolower($this->name));
    }

    /**
     * @return BelongsToMany<Topping, $this>
     */
    public function toppings(): BelongsToMany
    {
        return $this->belongsToMany(Topping::class);
    }

    /**
     * @param  Builder<ToppingCategory>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('sort_order');
    }
}
