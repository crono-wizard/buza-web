<?php

use App\Models\Branch;
use App\Models\Scopes\BranchScope;
use App\Models\User;
use App\Services\Branches\BranchContext;
use Tests\Fixtures\BranchScopedRow;

/*
 * HU-20 CA2 / RNF-13: a staff user cannot work in a branch that is not theirs,
 * whatever they send, and branch data fails closed without an active branch.
 */

beforeEach(function () {
    $this->mine = Branch::factory()->create(['name' => 'Mía']);
    $this->other = Branch::factory()->create(['name' => 'Ajena']);
    $this->staff = User::factory()->forBranches($this->mine)->create();
});

describe('manipulating the request', function () {
    it('refuses to select an unassigned branch from the form', function () {
        $staff = User::factory()->forBranches($this->mine, Branch::factory()->create())->create();

        $this->actingAs($staff)
            ->post(gestion('/sucursal'), ['branch_id' => $this->other->id])
            ->assertForbidden();

        expect(session('active_branch_id'))->toBeNull();
    });

    it('refuses to switch from an assigned branch to another one', function () {
        $this->actingAs($this->staff)->get(gestion('/'))->assertOk();

        $this->post(gestion('/sucursal'), ['branch_id' => $this->other->id])->assertForbidden();

        expect(session('active_branch_id'))->toBe($this->mine->id);
    });

    it('rejects an invalid branch id', function (mixed $branchId) {
        $this->actingAs($this->staff)
            ->post(gestion('/sucursal'), ['branch_id' => $branchId])
            ->assertSessionHasErrors('branch_id');
    })->with([null, 'abc', 999999]);

    it('drops a tampered session branch and falls back to an assigned one', function () {
        $this->actingAs($this->staff)
            ->withSession(['active_branch_id' => $this->other->id])
            ->get(gestion('/'))
            ->assertOk()
            ->assertSee('Sucursal Mía')
            ->assertDontSee('Sucursal Ajena');

        expect(app(BranchContext::class)->branchId())->toBe($this->mine->id);
    });

    it('keeps staff out of the administration', function (string $method, string $path) {
        $this->actingAs($this->staff)->call($method, gestion($path))->assertForbidden();
    })->with([
        ['GET', '/admin/sucursales'],
        ['GET', '/admin/sucursales/crear'],
        ['POST', '/admin/sucursales'],
        ['GET', '/admin/usuarios'],
        ['POST', '/admin/usuarios'],
        ['POST', '/modo/administracion'],
    ]);

    it('keeps staff out of editing a branch or a user', function () {
        $this->actingAs($this->staff)->put(gestion("/admin/sucursales/{$this->other->id}"), ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->staff)->patch(gestion("/admin/usuarios/{$this->staff->id}/estado"))->assertForbidden();

        expect($this->other->fresh()->name)->toBe('Ajena');
    });
});

describe('BranchScope and BelongsToBranch', function () {
    beforeEach(function () {
        $this->otherStaff = User::factory()->forBranches($this->other)->create();
    });

    it('returns no rows without an active branch (fails closed)', function () {
        app(BranchContext::class)->hydrate(null);

        expect(BranchScopedRow::count())->toBe(0)
            ->and(BranchScopedRow::withoutGlobalScope(BranchScope::class)->count())->toBe(2);
    });

    it('returns only the rows of the active branch', function () {
        app(BranchContext::class)->hydrate($this->mine);

        expect(BranchScopedRow::pluck('user_id')->all())->toBe([$this->staff->id])
            ->and(BranchScopedRow::find($this->otherStaff->id))->toBeNull();
    });

    it('assigns the active branch on create', function () {
        $user = User::factory()->admin()->create();
        app(BranchContext::class)->hydrate($this->mine);

        BranchScopedRow::create(['user_id' => $user->id]);

        expect(BranchScopedRow::find($user->id)->branch_id)->toBe($this->mine->id);
    });

    it('refuses to create a row in another branch', function () {
        $user = User::factory()->admin()->create();
        app(BranchContext::class)->hydrate($this->mine);

        expect(fn () => BranchScopedRow::create(['user_id' => $user->id, 'branch_id' => $this->other->id]))
            ->toThrow(LogicException::class, 'other than the active one');
    });

    it('refuses to create a row without an active branch', function () {
        $user = User::factory()->admin()->create();
        app(BranchContext::class)->hydrate(null);

        expect(fn () => BranchScopedRow::create(['user_id' => $user->id]))->toThrow(LogicException::class, 'No active branch');
    });

    it('lets an administration task write in a given branch with runFor', function () {
        $user = User::factory()->admin()->create();

        app(BranchContext::class)->runFor($this->other, fn () => BranchScopedRow::create(['user_id' => $user->id]));

        expect(BranchScopedRow::withoutGlobalScope(BranchScope::class)->find($user->id)->branch_id)->toBe($this->other->id);
    });

    it('uses the branch validated for the request, not the one sent', function () {
        $this->actingAs($this->staff)->withSession(['active_branch_id' => $this->other->id])->get(gestion('/'));

        expect(BranchScopedRow::pluck('branch_id')->unique()->all())->toBe([$this->mine->id]);
    });
});
