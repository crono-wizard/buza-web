<?php

use App\Enums\AppMode;
use App\Enums\LoginEvent;
use App\Models\Branch;
use App\Models\LoginLog;
use App\Models\User;
use App\Services\Branches\BranchContext;

/*
 * AUT-04 (active branch after login) and AUT-05 (admin modes), docs/arquitectura.md §5.
 */

beforeEach(function () {
    config(['auth.timebox_duration' => 0]);

    $this->padel = Branch::factory()->create(['code' => 'PAD', 'name' => 'Pádel']);
    $this->reforma = Branch::factory()->create(['code' => 'REF', 'name' => 'Reforma']);
});

function loginAs(string $username)
{
    return test()->post(gestion('/login'), ['username' => $username, 'password' => 'contrasena-segura']);
}

function staffIn(Branch ...$branches): User
{
    return User::factory()->forBranches(...$branches)->create([
        'username' => 'cajero',
        'password' => 'contrasena-segura',
    ]);
}

function activeBranchId(): ?int
{
    return session('active_branch_id');
}

describe('staff after login (AUT-04)', function () {
    it('goes straight in with a single branch', function () {
        staffIn($this->padel);

        loginAs('cajero')->assertRedirect('/');

        $this->get(gestion('/'))->assertOk()->assertSee('Sucursal Pádel')->assertSee('Modo Venta');
        expect(activeBranchId())->toBe($this->padel->id);
    });

    it('chooses among several branches', function () {
        staffIn($this->padel, $this->reforma);
        loginAs('cajero');

        $this->get(gestion('/'))->assertRedirect(gestion('/sucursal'));
        $this->get(gestion('/sucursal'))->assertOk()->assertSee('Pádel')->assertSee('Reforma');

        $this->post(gestion('/sucursal'), ['branch_id' => $this->reforma->id])
            ->assertRedirect(route('gestion.home'))
            ->assertSessionHas('status', 'Sucursal activa: Reforma.');

        $this->get(gestion('/'))->assertOk()->assertSee('Sucursal Reforma');
        expect(activeBranchId())->toBe($this->reforma->id);
    });

    it('only lists the active assigned branches', function () {
        $inactive = Branch::factory()->inactive()->create(['name' => 'Cerrada']);
        $other = Branch::factory()->create(['name' => 'Ajena']);
        staffIn($this->padel, $this->reforma, $inactive);
        loginAs('cajero');

        $this->get(gestion('/sucursal'))->assertSee('Pádel')->assertSee('Reforma')
            ->assertDontSee('Cerrada')->assertDontSee('Ajena');
    });

    it('counts only active branches: one active and one inactive goes straight in', function () {
        staffIn($this->padel, Branch::factory()->inactive()->create());
        loginAs('cajero');

        $this->get(gestion('/'))->assertOk();
        expect(activeBranchId())->toBe($this->padel->id);
    });

    it('rejects a staff user with no branch with a message', function () {
        User::factory()->withoutBranch()->create(['username' => 'cajero', 'password' => 'contrasena-segura']);
        loginAs('cajero');

        $this->get(gestion('/'))
            ->assertRedirect(gestion('/login'))
            ->assertSessionHas('status', 'No tienes una sucursal asignada. Contacta al administrador.');
        $this->assertGuest();
    });

    it('rejects a staff user whose only branch is inactive', function () {
        staffIn(Branch::factory()->inactive()->create());
        loginAs('cajero');

        $this->get(gestion('/'))->assertRedirect(gestion('/login'));
        $this->assertGuest();
    });

    it('lets a staff user with several branches change their password before choosing', function () {
        User::factory()->mustChangePassword()->forBranches($this->padel, $this->reforma)
            ->create(['username' => 'cajero', 'password' => 'contrasena-segura']);
        loginAs('cajero');

        $this->get(gestion('/contrasena'))->assertOk();
    });

    it('writes the chosen branch in the login log', function () {
        staffIn($this->padel, $this->reforma);
        loginAs('cajero');
        $this->post(gestion('/sucursal'), ['branch_id' => $this->reforma->id]);

        expect(LoginLog::where('event', LoginEvent::Success)->sole()->branch_id)->toBe($this->reforma->id);
    });

    it('writes the branch chosen automatically in the login log', function () {
        staffIn($this->padel);
        loginAs('cajero');
        $this->get(gestion('/'));

        expect(LoginLog::where('event', LoginEvent::Success)->sole()->branch_id)->toBe($this->padel->id);
    });

    it('regenerates the session when choosing a branch', function () {
        $staff = staffIn($this->padel, $this->reforma);
        $this->actingAs($staff)->get(gestion('/sucursal'));
        $before = session()->getId();

        $this->post(gestion('/sucursal'), ['branch_id' => $this->padel->id]);

        expect(session()->getId())->not->toBe($before);
    });

    it('has no admin mode switch', function () {
        $this->actingAs(staffIn($this->padel))->post(gestion('/modo/administracion'))->assertForbidden();
    });
});

describe('admin modes (AUT-05)', function () {
    it('starts in Administración mode without a branch', function () {
        adminUser(['username' => 'duena', 'password' => 'contrasena-segura']);
        loginAs('duena');
        $this->post(gestion('/two-factor-challenge'), ['code' => currentOtp()]);

        $this->get(gestion('/'))->assertOk()->assertSee('Modo Administración')->assertDontSee('Sucursal Pádel');
        expect(activeBranchId())->toBeNull()
            ->and(app(BranchContext::class)->mode())->toBe(AppMode::Admin);
    });

    it('enters Venta by choosing any active branch and goes back to Administración', function () {
        $admin = adminUser();

        $this->actingAs($admin)->get(gestion('/sucursal'))->assertOk()->assertSee('Pádel')->assertSee('Reforma');

        $this->post(gestion('/sucursal'), ['branch_id' => $this->padel->id])->assertRedirect(route('gestion.home'));
        $this->get(gestion('/'))->assertSee('Modo Venta')->assertSee('Sucursal Pádel');
        expect(app(BranchContext::class)->mode())->toBe(AppMode::Sale);

        $this->post(gestion('/modo/administracion'))
            ->assertRedirect(route('gestion.home'))
            ->assertSessionHas('status', 'Estás en modo Administración.');
        $this->get(gestion('/'))->assertSee('Modo Administración');
        expect(activeBranchId())->toBeNull();
    });

    it('cannot choose an inactive branch', function () {
        $inactive = Branch::factory()->inactive()->create(['name' => 'Cerrada']);

        $this->actingAs(adminUser())->get(gestion('/sucursal'))->assertDontSee('Cerrada');
        $this->post(gestion('/sucursal'), ['branch_id' => $inactive->id])->assertForbidden();

        expect(activeBranchId())->toBeNull();
    });

    it('keeps admins out of the administration in Venta mode', function () {
        $this->actingAs(adminUser())->withSession(['active_branch_id' => $this->padel->id])
            ->get(gestion('/admin/usuarios'))
            ->assertRedirect(route('gestion.home'))
            ->assertSessionHas('status', 'Esta sección es del modo Administración.');
    });

    it('needs no branch rows for admins', function () {
        $admin = adminUser();

        expect($admin->branches()->count())->toBe(0)
            ->and($admin->canUseBranch($this->padel))->toBeTrue();
    });
});

describe('revalidation on every request', function () {
    it('drops a branch deactivated mid-session', function () {
        $staff = staffIn($this->padel, $this->reforma);
        $this->actingAs($staff)->withSession(['active_branch_id' => $this->padel->id])->get(gestion('/'))->assertOk();

        $this->padel->update(['is_active' => false]);

        // One branch left: chosen automatically, with a notice.
        $this->get(gestion('/'))->assertOk()->assertSee('Sucursal Reforma');
        expect(activeBranchId())->toBe($this->reforma->id);
    });

    it('drops a branch unassigned mid-session and sends to choose', function () {
        $third = Branch::factory()->create();
        $staff = staffIn($this->padel, $this->reforma, $third);
        $this->actingAs($staff)->withSession(['active_branch_id' => $this->padel->id])->get(gestion('/'))->assertOk();

        $staff->branches()->detach($this->padel);

        $this->get(gestion('/'))->assertRedirect(gestion('/sucursal'));
        expect(activeBranchId())->toBeNull();
    });

    it('sends an admin in Venta back to Administración when the branch is deactivated', function () {
        $this->actingAs(adminUser())->withSession(['active_branch_id' => $this->padel->id]);
        $this->padel->update(['is_active' => false]);

        $this->get(gestion('/'))->assertOk()->assertSee('Modo Administración')
            ->assertSee('La sucursal activa ya no está disponible. Elige otra.');
    });

    it('ignores a branch id that no longer exists', function () {
        $this->actingAs(adminUser())->withSession(['active_branch_id' => 999999])
            ->get(gestion('/'))->assertOk()->assertSee('Modo Administración');

        expect(activeBranchId())->toBeNull();
    });
});

describe('runFor', function () {
    it('makes a branch active only inside the callback', function () {
        $context = app(BranchContext::class);
        $context->hydrate($this->padel);

        $inside = $context->runFor($this->reforma, fn () => $context->branchId());

        expect($inside)->toBe($this->reforma->id)
            ->and($context->branchId())->toBe($this->padel->id);
    });

    it('restores the branch even when the callback fails', function () {
        $context = app(BranchContext::class);

        expect(fn () => $context->runFor($this->reforma, fn () => throw new RuntimeException('x')))->toThrow(RuntimeException::class);
        expect($context->branch())->toBeNull();
    });
});
