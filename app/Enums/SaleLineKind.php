<?php

namespace App\Enums;

/**
 * Kind of a sale line (sale_items.kind). IceCream: size × mode with toppings,
 * quantity 1. Fixed: a fixed-price product by quantity (P-42). Topping: a
 * standalone topping by quantity, priced at its category extra price (P-47).
 * CategoryKind stays the kind of a product category.
 */
enum SaleLineKind: string
{
    case IceCream = 'ice_cream';
    case Fixed = 'fixed';
    case Topping = 'topping';

    /** Pieces sold by quantity, with no size nor toppings. */
    public function byQuantity(): bool
    {
        return $this !== self::IceCream;
    }
}
