<?php

use App\Models\Branch;
use App\Models\Product;
use App\Models\User;

/*
 * CAT-06 and the route group: catalog and price management is admin-only and in
 * Administración mode. Staff will only read the catalog inside the POS.
 */

beforeEach(function () {
    toppingCategories();
    $this->branch = Branch::factory()->create();
    $this->size = grande();
    $this->product = Product::factory()->create(['name' => 'Natural']);
});

function catalogRoutes(): array
{
    return [
        ['GET', '/admin/productos'], ['GET', '/admin/productos/crear'], ['POST', '/admin/productos'],
        ['GET', '/admin/productos/PRODUCT/editar'], ['PUT', '/admin/productos/PRODUCT'],
        ['GET', '/admin/tamanos'], ['POST', '/admin/tamanos'], ['PUT', '/admin/tamanos/SIZE'],
        ['GET', '/admin/toppings'], ['POST', '/admin/toppings'],
        ['GET', '/admin/precios'], ['PUT', '/admin/precios'], ['POST', '/admin/precios/aplicar-base'],
        ['GET', '/admin/precios/sucursales/BRANCH'], ['PUT', '/admin/precios/sucursales/BRANCH'],
    ];
}

function catalogUrl(string $path): string
{
    return gestion(str_replace(['PRODUCT', 'SIZE', 'BRANCH'], [test()->product->id, test()->size->id, test()->branch->id], $path));
}

it('forbids staff', function (string $method, string $path) {
    $staff = User::factory()->forBranches($this->branch)->create();

    $this->actingAs($staff)->call($method, catalogUrl($path), ['name' => 'X'])->assertForbidden();
})->with(catalogRoutes());

it('sends an admin in Venta mode back home', function (string $method, string $path) {
    $this->actingAs(adminUser())->withSession(['active_branch_id' => $this->branch->id])
        ->call($method, catalogUrl($path), ['name' => 'X'])
        ->assertRedirect(route('gestion.home'));
})->with(catalogRoutes());

it('requires login', function () {
    $this->get(gestion('/admin/precios'))->assertRedirect(route('login'));
});

it('leaves the catalog untouched after forbidden writes', function () {
    $staff = User::factory()->forBranches($this->branch)->create();

    $this->actingAs($staff)->put(gestion("/admin/productos/{$this->product->id}"), ['name' => 'Hackeado', 'sort_order' => 0]);

    expect($this->product->fresh()->name)->toBe('Natural');
});

it('shows the catalog menu to admins only', function () {
    $this->actingAs(adminUser())->get(gestion('/'))
        ->assertSee('href="'.route('admin.products.index').'"', false)
        ->assertSee('href="'.route('admin.sizes.index').'"', false)
        ->assertSee('href="'.route('admin.toppings.index').'"', false)
        ->assertSee('href="'.route('admin.prices.edit').'"', false);

    $this->actingAs(User::factory()->forBranches($this->branch)->create())->get(gestion('/'))
        ->assertDontSee('href="'.route('admin.prices.edit').'"', false);
});
