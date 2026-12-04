<?php

namespace App\Enums;

/**
 * CAT-07 (P-42): how a category is priced and sold. Also the kind of a sale
 * line. IceCream: size × mode matrix with toppings (only Helados). Fixed: each
 * product has its own price and is sold by quantity.
 */
enum CategoryKind: string
{
    case IceCream = 'ice_cream';
    case Fixed = 'fixed';
}
