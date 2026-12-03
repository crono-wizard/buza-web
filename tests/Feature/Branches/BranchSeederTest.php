<?php

use App\Models\Branch;
use Database\Seeders\BranchSeeder;

/*
 * SUC-04: initial branches Pádel (PAD) and Reforma (REF).
 */

it('seeds Pádel and Reforma with their manual series and 58 mm tickets', function () {
    $this->seed(BranchSeeder::class);

    expect(Branch::ordered()->get()->map->only(['code', 'name', 'slug', 'manual_folio_series', 'ticket_paper_width', 'is_active'])->all())
        ->toBe([
            ['code' => 'PAD', 'name' => 'Pádel', 'slug' => 'padel', 'manual_folio_series' => 'PAD-M', 'ticket_paper_width' => 58, 'is_active' => true],
            ['code' => 'REF', 'name' => 'Reforma', 'slug' => 'reforma', 'manual_folio_series' => 'REF-M', 'ticket_paper_width' => 58, 'is_active' => true],
        ]);

    expect(Branch::where('code', 'PAD')->sole())
        ->last_folio_number->toBe(0)
        ->last_manual_folio_number->toBe(0);
});

it('is idempotent and keeps later changes', function () {
    $this->seed(BranchSeeder::class);
    Branch::where('code', 'PAD')->update(['name' => 'Pádel Club', 'last_folio_number' => 40]);

    $this->seed(BranchSeeder::class);

    expect(Branch::count())->toBe(2)
        ->and(Branch::where('code', 'PAD')->sole())
        ->name->toBe('Pádel Club')
        ->last_folio_number->toBe(40);
});

it('runs from the database seeder', function () {
    $this->seed();

    expect(Branch::pluck('code')->sort()->values()->all())->toBe(['PAD', 'REF']);
});
