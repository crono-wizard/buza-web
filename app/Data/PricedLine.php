<?php

namespace App\Data;

use App\Enums\SaleLineKind;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;

/**
 * A validated order line with its catalog rows and its effective price: an
 * ice cream (size, mode, toppings), a fixed-price product with quantity (no
 * size, no toppings, P-42) or a standalone topping with quantity (no product
 * nor product category; $standalone holds the topping and the category it is
 * charged in, P-47).
 */
final readonly class PricedLine
{
    /**
     * @param  list<array{topping: Topping, category: ToppingCategory}>  $included
     * @param  list<array{topping: Topping, category: ToppingCategory}>  $extras  one topping per charged extra (P-12)
     * @param  array{topping: Topping, category: ToppingCategory}|null  $standalone  only in a standalone topping line
     */
    public function __construct(
        public ?Product $product,
        public ?ProductCategory $category,
        public ?Size $size,
        public PriceQuote|FixedQuote $quote,
        public array $included,
        public array $extras,
        public ?string $note,
        public ?array $standalone = null,
    ) {}

    public function kind(): SaleLineKind
    {
        return $this->quote instanceof PriceQuote ? SaleLineKind::IceCream : $this->quote->kind;
    }

    public function isIceCream(): bool
    {
        return $this->kind() === SaleLineKind::IceCream;
    }
}
