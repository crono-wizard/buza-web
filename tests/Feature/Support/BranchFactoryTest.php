<?php

use App\Models\Branch;
use App\Models\User;
use Database\Factories\BranchFactory;
use Symfony\Component\Finder\Finder;

/*
 * Test support: a random branch must never collide with the fixed codes the
 * tests use (it made CompleteSaleTest fail now and then with
 * "Duplicate entry 'PAD' for key 'branches_code_unique'").
 */

it('gives a staff user only the branches assigned with forBranches', function () {
    $padel = Branch::factory()->create(['code' => 'PAD']);
    $reforma = Branch::factory()->create(['code' => 'REF']);

    $user = User::factory()->forBranches($padel, $reforma)->create();

    expect($user->branches()->pluck('code')->sort()->values()->all())->toBe(['PAD', 'REF'])
        ->and(Branch::count())->toBe(2);
});

it('still gives a default branch to a staff user without forBranches', function () {
    $user = User::factory()->create();

    expect($user->branches()->count())->toBe(1);
});

it('leaves a staff user without branches when forBranches gets none', function () {
    expect(User::factory()->forBranches()->create()->branches()->count())->toBe(0);
});

it('starts every random branch code with the reserved prefix', function () {
    Branch::factory()->count(50)->create()->each(
        fn (Branch $branch) => expect($branch->code)->toStartWith(BranchFactory::RANDOM_CODE_PREFIX)->toHaveLength(3)
    );
});

it('never uses the reserved prefix in a fixed branch code', function () {
    $files = Finder::create()->files()->name('*.php')->in([base_path('tests'), base_path('database')]);
    $offending = [];

    foreach ($files as $file) {
        preg_match_all("/'code'\s*=>\s*'([A-Z]{3})'/", $file->getContents(), $matches);

        foreach ($matches[1] as $code) {
            if (str_starts_with($code, BranchFactory::RANDOM_CODE_PREFIX)) {
                $offending[] = "{$file->getRelativePathname()}: {$code}";
            }
        }
    }

    expect($offending)->toBe([]);
});
