<?php

use App\Enums\CategoryKind;
use App\Enums\ToppingMode;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Size;
use App\Models\User;

/*
 * P-42: categories (CAT-07), products by category (CAT-08), availability per
 * branch (CAT-09) and sizes sold only in some modes ("Cono").
 */

beforeEach(function () {
    $this->categories = toppingCategories();
    $this->actingAs($this->admin = adminUser());
});

describe('categories (CAT-07)', function () {
    it('starts with Helados, Panadería and Cafetería from the migration', function () {
        expect(ProductCategory::ordered()->get()->map(fn ($category) => [$category->name, $category->kind]))->toEqual(collect([
            ['Helados', CategoryKind::IceCream], ['Panadería', CategoryKind::Fixed], ['Cafetería', CategoryKind::Fixed],
        ]));
    });

    it('lists the categories without inline code', function () {
        fixedProduct('Brownie', null);

        $response = $this->get(gestion('/admin/categorias'))->assertOk()
            ->assertSee('Helados')->assertSee('Por tamaño y toppings')->assertSee('Panadería')->assertSee('1 producto');

        expectNoInlineCode($response->getContent());
    });

    it('creates a fixed-price category and logs it', function () {
        $this->get(gestion('/admin/categorias/crear'))->assertOk();
        $this->post(gestion('/admin/categorias'), ['name' => ' Fresas ', 'sort_order' => '4', 'is_active' => '1'])
            ->assertRedirect(route('admin.categories.index'))->assertSessionHas('status', 'Se creó la categoría Fresas.');

        $category = ProductCategory::where('name', 'Fresas')->sole();
        expect($category->kind)->toBe(CategoryKind::Fixed)->and($category->sort_order)->toBe(4)
            ->and(latestActivity('category.created')->properties)->toMatchArray(['name' => 'Fresas', 'kind' => 'fixed', 'is_active' => true]);
    });

    it('edits and deactivates a category, with before and after in the log', function () {
        $bakery = productCategory('Panadería');

        $this->put(gestion("/admin/categorias/{$bakery->id}"), ['name' => 'Pan', 'sort_order' => '2', 'is_active' => '0'])
            ->assertRedirect(route('admin.categories.index'));

        expect($bakery->fresh())->name->toBe('Pan')->is_active->toBeFalse()->kind->toBe(CategoryKind::Fixed)
            ->and(latestActivity('category.deactivated')->properties)->toBe([
                'before' => ['name' => 'Panadería', 'is_active' => true],
                'after' => ['name' => 'Pan', 'is_active' => false],
            ]);
    });

    it('rejects duplicated names', function () {
        $this->post(gestion('/admin/categorias'), ['name' => 'Cafetería', 'sort_order' => '1'])->assertSessionHasErrors('name');
    });

    it('reserves "Toppings sueltos" for the standalone toppings, on create and rename (P-47)', function (string $name) {
        $message = '"Toppings sueltos" está reservado para los toppings vendidos sueltos.';
        $bakery = productCategory('Panadería');

        $this->post(gestion('/admin/categorias'), ['name' => $name, 'sort_order' => '4', 'is_active' => '1'])
            ->assertSessionHasErrors(['name' => $message]);
        $this->put(gestion("/admin/categorias/{$bakery->id}"), ['name' => $name, 'sort_order' => '2', 'is_active' => '1'])
            ->assertSessionHasErrors(['name' => $message]);

        expect(ProductCategory::count())->toBe(3)->and($bakery->fresh()->name)->toBe('Panadería');
    })->with(['Toppings sueltos', 'TOPPINGS SUELTOS', 'tóppings  Sueltos', ' Toppings Sueltós ']);

    it('still allows names that only look alike', function () {
        $this->post(gestion('/admin/categorias'), ['name' => 'Toppings', 'sort_order' => '4', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->post(gestion('/admin/categorias'), ['name' => 'Toppings sueltos extra', 'sort_order' => '5', 'is_active' => '1'])->assertSessionHasNoErrors();
    });

    it('is only for admins', function () {
        $branch = Branch::factory()->create();
        $staff = User::factory()->forBranches($branch)->create();

        $this->actingAs($staff)->get(gestion('/admin/categorias'))->assertForbidden();
        $this->actingAs($staff)->post(gestion('/admin/categorias'), ['name' => 'X', 'sort_order' => '1'])->assertForbidden();
    });
});

describe('products by category (CAT-08)', function () {
    it('creates a fixed-price product without price and lists it as "Sin precio"', function () {
        $bakery = productCategory('Panadería');

        $this->get(gestion("/admin/productos/crear?categoria={$bakery->id}"))->assertOk()->assertSee('Se vende por pieza');
        $this->post(gestion('/admin/productos'), [
            'category_id' => $bakery->id, 'name' => 'Brownie', 'sort_order' => '1', 'is_active' => '1', 'show_on_website' => '1',
        ])->assertRedirect(route('admin.products.index'));

        $brownie = Product::where('name', 'Brownie')->sole();
        expect($brownie->category_id)->toBe($bakery->id)->and($brownie->price)->toBeNull()->and($brownie->all_branches)->toBeTrue()
            ->and(latestActivity('product.created')->properties)->toMatchArray(['name' => 'Brownie', 'category' => 'Panadería', 'all_branches' => true]);

        $response = $this->get(gestion('/admin/productos'))->assertOk()->assertSee('Brownie')->assertSee('Sin precio');
        expectNoInlineCode($response->getContent());
    });

    it('creates ice cream types in Helados when no category is sent', function () {
        $this->post(gestion('/admin/productos'), ['name' => 'Sabor', 'sort_order' => '1', 'is_active' => '1'])->assertRedirect();

        expect(Product::where('name', 'Sabor')->sole()->category->isIceCream())->toBeTrue();
    });

    it('moves a product between fixed-price categories but never to or from Helados', function () {
        $brownie = fixedProduct('Brownie', '35.00', attributes: ['sort_order' => 1]);
        $natural = Product::factory()->create(['name' => 'Natural']);
        $data = ['name' => 'Brownie', 'sort_order' => '1', 'is_active' => '1'];

        $this->put(gestion("/admin/productos/{$brownie->id}"), [...$data, 'category_id' => productCategory('Helados')->id])->assertSessionHasErrors('category_id');
        $this->put(gestion("/admin/productos/{$natural->id}"), ['name' => 'Natural', 'sort_order' => '1', 'category_id' => productCategory('Cafetería')->id])->assertSessionHasErrors('category_id');

        $this->put(gestion("/admin/productos/{$brownie->id}"), [...$data, 'category_id' => productCategory('Cafetería')->id])->assertSessionHasNoErrors();
        expect($brownie->fresh()->category->name)->toBe('Cafetería')
            ->and(latestActivity('product.updated')->properties)->toBe(['before' => ['category' => 'Panadería'], 'after' => ['category' => 'Cafetería']]);
    });

    it('does not show Helados in the category select of a fixed-price product', function () {
        $brownie = fixedProduct('Brownie', null);

        $response = $this->get(gestion("/admin/productos/{$brownie->id}/editar"))->assertOk()->assertSee('Cafetería');
        expect($response->getContent())->not->toContain('>Helados</option>');
        expectNoInlineCode($response->getContent());
    });
});

describe('availability per branch (CAT-09)', function () {
    it('limits a product to some branches and logs the change', function () {
        [$ref, $pad] = [Branch::factory()->create(['name' => 'Reforma']), Branch::factory()->create(['name' => 'Pádel'])];
        $brownie = fixedProduct('Brownie', '35.00');

        $this->put(gestion("/admin/productos/{$brownie->id}"), [
            'name' => 'Brownie', 'sort_order' => '1', 'is_active' => '1', 'all_branches' => '0', 'branch_ids' => [$ref->id],
        ])->assertSessionHasNoErrors();

        $brownie->refresh();
        expect($brownie->all_branches)->toBeFalse()
            ->and($brownie->isAvailableIn($ref))->toBeTrue()->and($brownie->isAvailableIn($pad))->toBeFalse()
            ->and(Product::availableIn($pad)->pluck('name')->all())->not->toContain('Brownie')
            ->and(latestActivity('product.availability_updated')->properties)->toBe([
                'before' => ['all_branches' => true, 'branches' => []],
                'after' => ['all_branches' => false, 'branches' => ['Reforma']],
            ]);

        $this->get(gestion('/admin/productos'))->assertSee('Solo Reforma');
    });

    it('requires at least one branch when not all', function () {
        $brownie = fixedProduct('Brownie', '35.00');

        $this->put(gestion("/admin/productos/{$brownie->id}"), ['name' => 'Brownie', 'sort_order' => '1', 'all_branches' => '0'])
            ->assertSessionHasErrors(['branch_ids' => 'Elige al menos una sucursal o marca "Todas las sucursales".']);
    });

    it('limits a size to some branches and logs the change', function () {
        $ref = Branch::factory()->create(['name' => 'Reforma']);
        $size = grande();

        $this->put(gestion("/admin/tamanos/{$size->id}"), ['name' => 'Grande', 'sort_order' => '1', 'is_active' => '1', 'all_branches' => '0', 'branch_ids' => [$ref->id]])
            ->assertSessionHasNoErrors();

        expect($size->fresh()->all_branches)->toBeFalse()
            ->and(latestActivity('size.availability_updated')->properties['after'])->toBe(['all_branches' => false, 'branches' => ['Reforma']]);
    });

    it('covers branches created later when all branches', function () {
        $brownie = fixedProduct('Brownie', '35.00');

        expect($brownie->isAvailableIn(Branch::factory()->create()))->toBeTrue();
    });
});

describe('sizes sold only in some modes (P-42, "Cono")', function () {
    it('creates a Cono with Sin toppings and Endulzados only', function () {
        $this->post(gestion('/admin/tamanos'), [
            'name' => 'Cono', 'sort_order' => '5', 'is_active' => '1',
            'prices' => [
                'none' => ['sold' => '1', 'price' => '30'],
                'sweet' => ['sold' => '1', 'price' => '40', 'included_toppings' => '1'],
                'healthy' => ['sold' => '0', 'price' => '', 'included_toppings' => ''],
                'mixed' => ['sold' => '0'],
            ],
        ])->assertRedirect(route('admin.sizes.index'));

        $cono = Size::where('name', 'Cono')->sole()->load('prices');
        expect($cono->prices->map(fn ($price) => [$price->topping_mode, (string) $price->price, $price->included_toppings])->all())->toEqual([
            [ToppingMode::None, '30.00', 0], [ToppingMode::Sweet, '40.00', 1],
        ])->and(latestActivity('size.created')->properties['prices'])->toBe([
            'none' => ['price' => '30.00', 'included_toppings' => 0],
            'sweet' => ['price' => '40.00', 'included_toppings' => 1],
        ]);
    });

    it('needs at least one mode sold', function () {
        $modes = collect(ToppingMode::cases())->mapWithKeys(fn ($mode) => [$mode->value => ['sold' => '0']])->all();

        $this->post(gestion('/admin/tamanos'), ['name' => 'Nada', 'sort_order' => '1', 'prices' => $modes])->assertSessionHasErrors('prices');
        expect(Size::where('name', 'Nada')->exists())->toBeFalse();
    });

    it('still requires the price of every mode that is sold', function () {
        $this->post(gestion('/admin/tamanos'), ['name' => 'Cono', 'sort_order' => '1', 'prices' => [
            'none' => ['sold' => '1', 'price' => ''],
        ]])->assertSessionHasErrors(['prices.none.price', 'prices.sweet.price']);
    });

    it('shows the "Se vende" checkboxes without inline code', function () {
        $response = $this->get(gestion('/admin/tamanos/crear'))->assertOk()->assertSee('Se vende')->assertSee('Sucursales donde se vende');

        expectNoInlineCode($response->getContent());
    });
});
