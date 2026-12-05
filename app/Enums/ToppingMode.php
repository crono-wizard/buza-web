<?php

namespace App\Enums;

use App\Models\ToppingCategory;

/**
 * Topping mode of an ice cream (docs/modelo-datos.md §3.2). "Mixto" allows
 * included toppings of both categories; "none" has no toppings nor extras.
 * Extras of both categories go with every mode that has toppings (P-46).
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
     * Codes of the topping categories this mode chooses its included toppings from.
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

    /**
     * Codes of the topping categories this mode can charge extras of (P-46):
     * both with toppings, none for "Sin toppings".
     *
     * @return list<string>
     */
    public function extraCategoryCodes(): array
    {
        return $this->allowsToppings() ? [ToppingCategory::SWEET, ToppingCategory::HEALTHY] : [];
    }

    public function allowsToppings(): bool
    {
        return $this !== self::None;
    }
}
