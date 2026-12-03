<?php

namespace App\Services\Legacy;

use Illuminate\Support\Str;

/**
 * Legacy names are free text: they are matched by a normalized form (no
 * accents, lower case, single spaces), as docs/modelo-datos.md §6 says.
 */
final class LegacyName
{
    public static function clean(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    public static function normalize(string $name): string
    {
        return Str::lower(Str::ascii(self::clean($name)));
    }
}
