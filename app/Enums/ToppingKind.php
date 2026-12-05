<?php

namespace App\Enums;

/**
 * A topping of a sale line: included in an ice cream (price 0), extra in an
 * ice cream (charged, P-12) or the topping of a standalone topping line
 * (P-47: exactly one per line of kind "topping"; the quantity is the line's).
 */
enum ToppingKind: string
{
    case Included = 'included';
    case Extra = 'extra';
    case Standalone = 'standalone';
}
