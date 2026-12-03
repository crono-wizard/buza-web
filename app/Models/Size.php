<?php

namespace App\Models;

use App\Enums\ToppingMode;
use Database\Factories\SizeFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cup size (CAT-02). Always has one base price per topping mode (CreateSize).
 */
class Size extends Model
{
    /** @use HasFactory<SizeFactory> */
    use HasFactory;

    protected $fillable = ['name', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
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
