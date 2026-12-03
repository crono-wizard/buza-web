<?php

namespace App\Services\Legacy;

/**
 * What buza:import-legacy-catalog did, to print at the end.
 */
final class LegacyCatalogReport
{
    /** @var array<string, int> */
    public array $counts = [];

    /** @var list<string> */
    public array $extraPrices = [];

    /** @var list<string> toppings merged from several legacy rows */
    public array $merged = [];

    /** @var list<string> names that look like the same topping */
    public array $possibleDuplicates = [];

    /** @var list<string> what could not be mapped */
    public array $unmapped = [];

    public function count(string $key): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
    }

    public function get(string $key): int
    {
        return $this->counts[$key] ?? 0;
    }
}
