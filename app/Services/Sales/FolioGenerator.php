<?php

namespace App\Services\Sales;

use App\Models\Branch;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Regular folio of a branch (SUC-03, POS-07): PAD-000123. Must run inside the
 * sale transaction: the branch row is locked until commit, so two cashiers
 * never get the same number, and a rolled back sale does not use one.
 * UNIQUE(branch_id, is_manual, folio_number) and UNIQUE(folio) back it up.
 */
class FolioGenerator
{
    /**
     * @return array{0: int, 1: string} number and visible folio
     */
    public function nextRegular(Branch $branch): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('El folio solo se asigna dentro de la transacción de la venta.');
        }

        $locked = Branch::whereKey($branch->id)->lockForUpdate()->firstOrFail(['id', 'code', 'last_folio_number']);
        $number = $locked->last_folio_number + 1;

        Branch::whereKey($branch->id)->update(['last_folio_number' => $number]);

        return [$number, self::format($locked->code, $number)];
    }

    public static function format(string $code, int $number): string
    {
        return sprintf('%s-%06d', $code, $number);
    }
}
