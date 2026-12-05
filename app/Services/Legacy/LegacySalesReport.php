<?php

namespace App\Services\Legacy;

use App\Services\Pricing\Money;

/**
 * What buza:import-legacy-sales found or did (MIG-09, P-45): the same report
 * for --dry-run and a real run. abortReason set = nothing was written.
 */
class LegacySalesReport
{
    public int $sourceRows = 0;

    public int $sourceSales = 0;

    public int $salesToImport = 0;

    public int $linesToImport = 0;

    public int $alreadyImportedSales = 0;

    public int $keptFolios = 0;

    public int $positionalExtrasLines = 0;

    /** Lines whose product, size or mode is not in the catalog: abort. */
    public int $blockingUnmapped = 0;

    public ?int $maxKeptFolio = null;

    public ?int $lastFolioBefore = null;

    public ?int $lastFolioAfter = null;

    public bool $initial = true;

    public bool $written = false;

    public ?string $abortReason = null;

    public string $sourceSha256 = '';

    /** @var list<string> "LEG-000001 ← undefined (2026-08-10 03:37 p.m. · zaid)" */
    public array $legFolios = [];

    /** @var list<string> usernames */
    public array $usersCreated = [];

    /** @var list<string> */
    public array $unmapped = [];

    /** @var list<string> lines whose extras stay only in extras_total (all toppings as included) */
    public array $extrasFallback = [];

    /** @var list<string> rows already imported that changed in the source (not touched) */
    public array $changes = [];

    /** @var list<string> rows that cannot be read as recorded: abort */
    public array $errors = [];

    /** @var array<string, array{sales: int, net: Money, cash: Money, card: Money}> by month (Y-m) of the sales to import */
    public array $byMonth = [];

    public function aborted(): bool
    {
        return $this->abortReason !== null;
    }

    public function total(string $key): Money
    {
        return array_reduce($this->byMonth, fn (Money $carry, array $month) => $carry->plus($month[$key]), Money::zero());
    }

    /**
     * Counts for the activity log (one record per run, BIT-01).
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'source_sha256' => $this->sourceSha256,
            'import_type' => $this->initial ? 'initial' : 'incremental',
            'source_rows' => $this->sourceRows,
            'source_sales' => $this->sourceSales,
            'sales_imported' => $this->salesToImport,
            'lines_imported' => $this->linesToImport,
            'already_imported' => $this->alreadyImportedSales,
            'folios_kept' => $this->keptFolios,
            'folios_leg' => count($this->legFolios),
            'users_created' => $this->usersCreated,
            'unmapped' => count($this->unmapped),
            'extras_fallback' => count($this->extrasFallback),
            'changes_detected' => count($this->changes),
            'net_total' => $this->total('net')->toDecimal(),
            'cash_total' => $this->total('cash')->toDecimal(),
            'card_total' => $this->total('card')->toDecimal(),
            'last_folio_number' => $this->lastFolioAfter,
        ];
    }
}
