<?php

namespace App\Actions\Branches;

use App\Models\Branch;
use Illuminate\Support\Str;

/**
 * SUC-01: creates a branch with a unique slug taken from its name. The slug is
 * not edited afterwards so the public site URLs stay stable.
 */
class CreateBranch
{
    /**
     * @param  array<string, mixed>  $data  validated BranchRequest data
     */
    public function handle(array $data): Branch
    {
        $branch = new Branch($data);
        $branch->forceFill(['slug' => $this->uniqueSlug($data['name'])])->save();

        return $branch;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'sucursal';
        $slug = $base;

        for ($i = 2; Branch::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
