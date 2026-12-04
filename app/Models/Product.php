<?php

namespace App\Models;

use App\Enums\CategoryKind;
use App\Models\Concerns\AvailableInBranches;
use App\Services\Pricing\Money;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A product of a category (CAT-01, CAT-08). In Helados it is an ice cream type
 * (Natural, Sabor, Combinado) that does not affect the price (P-13): price is
 * always null. In a fixed-price category it has its own base price (null =
 * "Sin precio") and per-branch overrides (PRE-08). Available in every branch
 * or only in some (CAT-09). Deactivated instead of deleted (CAT-05).
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use AvailableInBranches, HasFactory;

    protected $fillable = ['name', 'description', 'sort_order', 'is_active', 'show_on_website'];

    /** Sold in every branch unless limited (CAT-09); same default as the column. */
    protected $attributes = ['all_branches' => true];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'show_on_website' => 'boolean',
            'all_branches' => 'boolean',
            'price' => 'decimal:2',
        ];
    }

    /** Base price, or null when it has none ("Sin precio"). */
    public function money(): ?Money
    {
        return $this->price === null ? null : Money::of($this->price);
    }

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /**
     * @return HasMany<BranchProductPrice, $this>
     */
    public function branchPrices(): HasMany
    {
        return $this->hasMany(BranchProductPrice::class);
    }

    /**
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Products of a fixed-price category (not ice cream types).
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function fixedPrice(Builder $query): void
    {
        $query->whereHas('category', fn (Builder $category) => $category->where('kind', CategoryKind::Fixed));
    }

    /**
     * Ice cream types (Helados).
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function iceCream(Builder $query): void
    {
        $query->whereHas('category', fn (Builder $category) => $category->where('kind', CategoryKind::IceCream));
    }

    /**
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }
}
