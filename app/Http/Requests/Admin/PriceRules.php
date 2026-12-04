<?php

namespace App\Http\Requests\Admin;

/**
 * Validation of money typed in admin forms: 0 to 99,999,999.99, up to two
 * decimals, no signs or separators, exactly what Money::of() and DECIMAL(10,2)
 * accept. Included toppings 0..MAX_INCLUDED.
 */
final class PriceRules
{
    public const PATTERN = '/^\d{1,8}(\.\d{1,2})?$/';

    public const MAX_INCLUDED = 10;

    public const MESSAGE = 'El campo :attribute debe ser un importe como 85 o 85.50.';

    /** @return list<string> */
    public static function required(): array
    {
        return ['required', 'string', 'regex:'.self::PATTERN];
    }

    /** @return list<string> */
    public static function optional(): array
    {
        return ['nullable', 'string', 'regex:'.self::PATTERN];
    }

    /** @return list<string> */
    public static function included(): array
    {
        return ['required', 'integer', 'between:0,'.self::MAX_INCLUDED];
    }
}
