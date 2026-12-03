<?php

use App\Models\Branch;
use App\Models\User;

/*
 * Management navigation: active branch and mode visible, menu by role and mode.
 */

beforeEach(function () {
    $this->padel = Branch::factory()->create(['name' => 'Pádel']);
});

it('shows admins in Administración the administration menu', function () {
    $response = $this->actingAs(adminUser())->get(gestion('/'))->assertOk()
        ->assertSee('Modo Administración')
        ->assertSee('href="'.route('admin.branches.index').'"', false)
        ->assertSee('href="'.route('admin.users.index').'"', false)
        ->assertSee('Modo Venta')
        ->assertSee('Cambiar contraseña')->assertSee('Verificación en dos pasos')->assertSee('Cerrar sesión');

    expectNoInlineCode($response->getContent());
});

it('shows admins in Venta the branch and the way back', function () {
    $this->actingAs(adminUser())->withSession(['active_branch_id' => $this->padel->id])
        ->get(gestion('/'))->assertOk()
        ->assertSee('Modo Venta')->assertSee('Sucursal Pádel')
        ->assertSee('action="'.route('mode.admin').'"', false)
        ->assertDontSee('href="'.route('admin.users.index').'"', false);
});

it('shows staff their branch and no administration', function () {
    $response = $this->actingAs(User::factory()->forBranches($this->padel)->create())
        ->get(gestion('/'))->assertOk()
        ->assertSee('Sucursal Pádel')
        ->assertDontSee('href="'.route('admin.branches.index').'"', false)
        ->assertDontSee('href="'.route('admin.users.index').'"', false)
        ->assertDontSee('Modo Administración')
        ->assertDontSee('Cambiar sucursal');

    expectNoInlineCode($response->getContent());
});

it('offers staff with several branches to change it', function () {
    $staff = User::factory()->forBranches($this->padel, Branch::factory()->create())->create();

    $this->actingAs($staff)->withSession(['active_branch_id' => $this->padel->id])
        ->get(gestion('/'))->assertSee('Cambiar sucursal');
});

it('marks the current section', function () {
    $this->actingAs(adminUser())->get(gestion('/admin/usuarios'))
        ->assertSee('href="'.route('admin.users.index').'" class="inline-flex min-h-11 items-center rounded-lg px-4 text-base font-medium bg-buza-blue/10', false);
});

it('renders the branch selection screen without inline code', function () {
    $response = $this->actingAs(adminUser())->get(gestion('/sucursal'))->assertOk()->assertSee('Elige la sucursal');

    expectNoInlineCode($response->getContent());
});
