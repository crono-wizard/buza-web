<?php

namespace Tests\Fixtures;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * Test-only model to exercise BelongsToBranch / BranchScope before the first
 * real branch model (sales, cash sessions) exists. Uses branch_user because it
 * already has a branch_id column (creating a table inside a test would commit
 * the RefreshDatabase transaction on MariaDB).
 */
class BranchScopedRow extends Model
{
    use BelongsToBranch;

    protected $table = 'branch_user';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
