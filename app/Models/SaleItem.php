<?php

namespace App\Models;

use App\Enums\SaleLineKind;
use App\Enums\ToppingKind;
use App\Enums\ToppingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * One line of a sale, with frozen names and prices: an ice cream (kind
 * ice_cream: size, mode, toppings, quantity 1), a fixed-price product (kind
 * fixed: quantity, no size or toppings, P-42) or a standalone topping (kind
 * topping: quantity, no product nor product category; product_name holds the
 * frozen topping name and category_name "Toppings sueltos"; its topping and
 * topping category are in its one "standalone" child, P-47). product_id is kept for a
 * future inventory. Reached through its sale (already branch-checked);
 * branch_id is copied for reports.
 */
class SaleItem extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => SaleLineKind::class,
            'category_id' => 'integer',
            'topping_mode' => ToppingMode::class,
            'included_toppings' => 'integer',
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'extras_total' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    /** Frozen category name of the standalone topping lines (P-47); reserved for product categories. */
    public const STANDALONE_CATEGORY_NAME = 'Toppings sueltos';

    /** P-47: a product category cannot take the name of the standalone toppings (case, accents and spaces aside). */
    public static function isReservedCategoryName(string $name): bool
    {
        $normalize = fn (string $text) => Str::lower(Str::ascii((string) preg_replace('/\s+/u', ' ', trim($text))));

        return $normalize($name) === $normalize(self::STANDALONE_CATEGORY_NAME);
    }

    public function isIceCream(): bool
    {
        return $this->kind === SaleLineKind::IceCream;
    }

    public function isFixed(): bool
    {
        return $this->kind === SaleLineKind::Fixed;
    }

    public function isTopping(): bool
    {
        return $this->kind === SaleLineKind::Topping;
    }

    /** P-47: the topping of a standalone topping line (its only child). */
    public function standaloneTopping(): ?SaleItemTopping
    {
        return $this->isTopping() ? $this->toppings->firstWhere('kind', ToppingKind::Standalone) : null;
    }

    /** "Kiwi (extra endulzado)": a standalone topping with the category it was charged in. */
    public function standaloneLabel(): string
    {
        $topping = $this->standaloneTopping();

        return $topping === null ? $this->product_name : "{$this->product_name} ({$topping->category->extraLabel()})";
    }

    /**
     * @return HasMany<SaleItemTopping, $this>
     */
    public function toppings(): HasMany
    {
        return $this->hasMany(SaleItemTopping::class)->orderBy('id');
    }
}
