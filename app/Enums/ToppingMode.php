<?php

namespace App\Enums;

use App\Models\ToppingCategory;

/**
 * Topping mode of an ice cream (docs/modelo-datos.md §3.2). "Mixto" allows
 * toppings of both categories; "none" has no toppings nor extras.
 */
enum ToppingMode: string
{
    case None = 'none';
    case Sweet = 'sweet';
    case Healthy = 'healthy';
    case Mixed = 'mixed';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Sin toppings',
            self::Sweet => 'Endulzados',
            self::Healthy => 'Sanísimos',
            self::Mixed => 'Mixto',
        };
    }

    /**
     * Codes of the topping categories this mode can choose from (and charge extras of).
     *
     * @return list<string>
     */
    public function categoryCodes(): array
    {
        return match ($this) {
            self::None => [],
            self::Sweet => [ToppingCategory::SWEET],
            self::Healthy => [ToppingCategory::HEALTHY],
            self::Mixed => [ToppingCategory::SWEET, ToppingCategory::HEALTHY],
        };
    }

    public function allowsToppings(): bool
    {
        return $this !== self::None;
    }
}
