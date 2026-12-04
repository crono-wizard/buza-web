<?php

namespace App\Data;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;

/**
 * A validated order line with its catalog rows and its effective price: an
 * ice cream (size, mode, toppings) or a fixed-price product with quantity
 * (no size, no toppings, P-42).
 */
final readonly class PricedLine
{
    /**
     * @param  list<array{topping: Topping, category: ToppingCategory}>  $included
     * @param  list<array{topping: Topping, category: ToppingCategory}>  $extras  one topping per charged extra (P-12)
     */
    public function __construct(
        public Product $product,
        public ProductCategory $category,
        public ?Size $size,
        public PriceQuote|FixedQuote $quote,
        public array $included,
        public array $extras,
        public ?string $note,
    ) {}

    public function isIceCream(): bool
    {
        return $this->quote instanceof PriceQuote;
    }
}
