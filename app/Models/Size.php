<?php

namespace App\Models;

use App\Enums\ToppingMode;
use App\Models\Concerns\AvailableInBranches;
use Database\Factories\SizeFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cup size (CAT-02). Has a base price for each topping mode it is sold in
 * (a "Cono" may have only none and sweet, P-42): a mode without a row is not
 * sold. Available in every branch or only in some (CAT-09).
 */
class Size extends Model
{
    /** @use HasFactory<SizeFactory> */
    use AvailableInBranches, HasFactory;

    protected $fillable = ['name', 'sort_order', 'is_active'];

    /** Sold in every branch unless limited (CAT-09); same default as the column. */
    protected $attributes = ['all_branches' => true];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'all_branches' => 'boolean',
        ];
    }

    /**
     * @return HasMany<SizePrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(SizePrice::class);
    }

    public function priceFor(ToppingMode $mode): ?SizePrice
    {
        return $this->prices->firstWhere('topping_mode', $mode);
    }

    /**
     * @param  Builder<Size>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<Size>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }
}
