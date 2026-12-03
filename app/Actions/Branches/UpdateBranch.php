<?php

namespace App\Actions\Branches;

use App\Models\Branch;
use Illuminate\Validation\ValidationException;

/**
 * SUC-01: updates a branch. Once it issued folios, its code and manual series
 * can no longer change (they are printed on tickets and pads). Deactivating it
 * (SUC-02) keeps all its history; users lose it on their next request.
 */
class UpdateBranch
{
    private const FROZEN = ['code', 'manual_folio_series'];

    /**
     * @param  array<string, mixed>  $data  validated BranchRequest data
     *
     * @throws ValidationException
     */
    public function handle(Branch $branch, array $data): Branch
    {
        if ($branch->hasIssuedFolios()) {
            $errors = collect(self::FROZEN)
                ->filter(fn (string $field) => $data[$field] !== $branch->{$field})
                ->mapWithKeys(fn (string $field) => [$field => 'No se puede cambiar: la sucursal ya emitió folios.']);

            if ($errors->isNotEmpty()) {
                throw ValidationException::withMessages($errors->all());
            }
        }

        $branch->update($data);

        return $branch;
    }
}
