<?php

namespace App\Models;

use App\Enums\CategoryKind;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * CAT-07 (P-42): a group of products in the POS tabs and the reports. Helados
 * (kind ice_cream) is created by the migration and is the only one of its
 * kind; categories created from the app are fixed-price. The kind never
 * changes. Deactivated instead of deleted.
 */
class ProductCategory extends Model
{
    protected $fillable = ['name', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'kind' => CategoryKind::class,
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** Helados: the ice cream category (always exists, created by the migration). */
    public static function iceCream(): self
    {
        return static::where('kind', CategoryKind::IceCream)->firstOrFail();
    }

    public function isIceCream(): bool
    {
        return $this->kind === CategoryKind::IceCream;
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }

    /**
     * @param  Builder<ProductCategory>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<ProductCategory>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }
}
