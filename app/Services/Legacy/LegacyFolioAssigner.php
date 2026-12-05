<?php

namespace App\Services\Legacy;

use App\Models\Branch;
use App\Models\Sale;
use App\Services\Sales\FolioGenerator;

/**
 * MIG-03 (P-45). Sales are given oldest first: a valid number (digits, ≥ 1)
 * not yet taken in the regular series of PAD keeps it (PAD-002183); an invalid
 * one or a number already taken gets the next LEG-%06d, after the highest LEG
 * already imported. The original text always goes to legacy_folio.
 */
class LegacyFolioAssigner
{
    public const LEG_PREFIX = 'LEG-';

    public int $kept = 0;

    public ?int $maxKept = null;

    /** @var list<string> */
    public array $legFolios = [];

    /** @var array<int, true> regular numbers already used in the branch */
    private array $taken;

    private int $nextLeg;

    private string $branchCode;

    public function __construct(int $branchId)
    {
        $this->branchCode = Branch::whereKey($branchId)->value('code');
        $this->taken = array_fill_keys(
            Sale::acrossBranches()->where('branch_id', $branchId)->where('is_manual', false)->whereNotNull('folio_number')->pluck('folio_number')->all(),
            true,
        );
        $this->nextLeg = 1 + (int) Sale::acrossBranches()->where('is_legacy', true)->where('folio', 'like', self::LEG_PREFIX.'%')
            ->pluck('folio')
            ->map(fn (string $folio) => (int) substr($folio, strlen(self::LEG_PREFIX)))
            ->max();
    }

    /**
     * @return array{0: string, 1: ?int} [folio, folio_number]
     */
    public function assign(string $original, string $where): array
    {
        $number = preg_match('/^\d{1,9}$/', $original) ? (int) $original : 0;

        if ($number >= 1 && ! isset($this->taken[$number])) {
            $this->taken[$number] = true;
            $this->kept++;
            $this->maxKept = max($this->maxKept ?? 0, $number);

            return [FolioGenerator::format($this->branchCode, $number), $number];
        }

        $folio = sprintf('%s%06d', self::LEG_PREFIX, $this->nextLeg++);
        $why = $number >= 1 ? 'número ya usado' : 'folio no válido';
        $this->legFolios[] = "{$folio} ← \"{$original}\" ({$why}; {$where})";

        return [$folio, null];
    }
}
