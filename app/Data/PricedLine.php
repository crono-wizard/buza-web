<?php

namespace App\Data;

use App\Models\Product;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;

/**
 * A validated order line with its catalog rows and its effective price.
 */
final readonly class PricedLine
{
    /**
     * @param  list<array{topping: Topping, category: ToppingCategory}>  $included
     * @param  list<array{topping: Topping, category: ToppingCategory}>  $extras  one topping per charged extra (P-12)
     */
    public function __construct(
        public Product $product,
        public Size $size,
        public PriceQuote $quote,
        public array $included,
        public array $extras,
        public ?string $note,
    ) {}
}
