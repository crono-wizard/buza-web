<?php

use App\Enums\ToppingMode;
use App\Models\Product;
use App\Models\Size;
use App\Models\Topping;

/*
 * CAT-01..05: products, sizes and toppings (admin, Administración mode).
 */

beforeEach(function () {
    $this->categories = toppingCategories();
    $this->actingAs(adminUser());
});

describe('products (CAT-01)', function () {
    it('lists products', function () {
        Product::factory()->create(['name' => 'Natural', 'show_on_website' => true]);
        Product::factory()->inactive()->create(['name' => 'Viejo']);

        $response = $this->get(gestion('/admin/productos'))->assertOk()
            ->assertSee('Natural')->assertSee('Visible en el sitio')->assertSee('Viejo')->assertSee('Inactivo');

        expectNoInlineCode($response->getContent());
    });

    it('creates a product with a unique slug', function () {
        Product::factory()->create(['name' => 'Otro', 'slug' => 'sabor']);

        $this->get(gestion('/admin/productos/crear'))->assertOk();
        $this->post(gestion('/admin/productos'), [
            'name' => ' Sabor ', 'description' => 'Yogurt con sabor.', 'sort_order' => '2', 'is_active' => '1', 'show_on_website' => '1',
        ])->assertRedirect(route('admin.products.index'))->assertSessionHas('status', 'Se creó el producto Sabor.');

        expect(Product::where('name', 'Sabor')->sole())
            ->slug->toBe('sabor-2')->description->toBe('Yogurt con sabor.')->sort_order->toBe(2)
            ->is_active->toBeTrue()->show_on_website->toBeTrue();
    });

    it('edits and deactivates a product, keeping its slug', function () {
        $product = Product::factory()->create(['name' => 'Natural', 'slug' => 'natural']);

        $this->get(gestion("/admin/productos/{$product->id}/editar"))->assertOk()->assertSee('Editar Natural');
        $this->put(gestion("/admin/productos/{$product->id}"), ['name' => 'Natural griego', 'sort_order' => '1', 'is_active' => '0'])
            ->assertRedirect(route('admin.products.index'));

        expect($product->fresh())->name->toBe('Natural griego')->slug->toBe('natural')->is_active->toBeFalse()->show_on_website->toBeFalse();
    });

    it('validates products', function (array $form, string $field) {
        Product::factory()->create(['name' => 'Natural']);

        $this->post(gestion('/admin/productos'), $form + ['name' => 'Nuevo', 'sort_order' => '1'])->assertSessionHasErrors($field);
    })->with([
        'missing name' => [['name' => ''], 'name'],
        'taken name' => [['name' => 'NATURAL'], 'name'],
        'long name' => [['name' => str_repeat('a', 81)], 'name'],
        'bad order' => [['sort_order' => '-1'], 'sort_order'],
    ]);
});

describe('sizes (CAT-02)', function () {
    function sizeForm(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'Mediano',
            'sort_order' => '3',
            'is_active' => '1',
            'prices' => [
                'none' => ['price' => '78'],
                'sweet' => ['price' => '95.50', 'included_toppings' => '2'],
                'healthy' => ['price' => '105', 'included_toppings' => '2'],
                'mixed' => ['price' => '105', 'included_toppings' => '3'],
            ],
        ], $overrides);
    }

    it('lists sizes with their prices', function () {
        grande();

        $response = $this->get(gestion('/admin/tamanos'))->assertOk()
            ->assertSee('Grande')->assertSee('Endulzados $105.00')->assertSee('Mixto $115.00');

        expectNoInlineCode($response->getContent());
    });

    it('creates a size with its four base prices', function () {
        $this->get(gestion('/admin/tamanos/crear'))->assertOk()->assertSee('name="prices[mixed][included_toppings]"', false);

        $this->post(gestion('/admin/tamanos'), sizeForm())
            ->assertRedirect(route('admin.sizes.index'))->assertSessionHas('status', 'Se creó el tamaño Mediano.');

        $size = Size::where('name', 'Mediano')->sole()->load('prices');
        expect($size->prices)->toHaveCount(4)
            ->and($size->priceFor(ToppingMode::None))->price->toBe('78.00')->included_toppings->toBe(0)
            ->and($size->priceFor(ToppingMode::Sweet))->price->toBe('95.50')->included_toppings->toBe(2)
            ->and($size->priceFor(ToppingMode::Mixed))->price->toBe('105.00')->included_toppings->toBe(3);
    });

    it('ignores included toppings sent for "sin toppings"', function () {
        $this->post(gestion('/admin/tamanos'), sizeForm(['prices' => ['none' => ['included_toppings' => '4']]]))->assertSessionHasNoErrors();

        expect(Size::where('name', 'Mediano')->sole()->prices()->where('topping_mode', 'none')->value('included_toppings'))->toBe(0);
    });

    it('validates sizes', function (array $overrides, string $field) {
        grande();

        $this->post(gestion('/admin/tamanos'), sizeForm($overrides))->assertSessionHasErrors($field);

        expect(Size::where('name', 'Mediano')->exists())->toBeFalse();
    })->with([
        'taken name' => [['name' => 'grande'], 'name'],
        'missing name' => [['name' => ''], 'name'],
        'missing price' => [['prices' => ['healthy' => ['price' => '']]], 'prices.healthy.price'],
        'bad price' => [['prices' => ['sweet' => ['price' => '9.999']]], 'prices.sweet.price'],
        'too many included' => [['prices' => ['mixed' => ['included_toppings' => '11']]], 'prices.mixed.included_toppings'],
    ]);

    it('edits and deactivates a size without touching its prices', function () {
        $size = grande();

        $this->get(gestion("/admin/tamanos/{$size->id}/editar"))->assertOk()->assertDontSee('name="prices[', false);
        $this->put(gestion("/admin/tamanos/{$size->id}"), ['name' => 'Grande XL', 'sort_order' => '5', 'is_active' => '0'])
            ->assertRedirect(route('admin.sizes.index'));

        expect($size->fresh())->name->toBe('Grande XL')->sort_order->toBe(5)->is_active->toBeFalse()
            ->and($size->prices()->count())->toBe(4)
            ->and($size->priceFor(ToppingMode::Sweet)->fresh()->price)->toBe('105.00');
    });
});

describe('toppings (CAT-03)', function () {
    it('lists toppings and filters by category', function () {
        Topping::factory()->inCategories('sweet', 'healthy')->create(['name' => 'Kiwi']);
        Topping::factory()->inCategories('sweet')->create(['name' => 'Mazapan']);
        Topping::factory()->inCategories('healthy')->create(['name' => 'Chia']);

        $response = $this->get(gestion('/admin/toppings'))->assertOk()
            ->assertSee('Kiwi')->assertSee('Endulzados y Sanísimos')->assertSee('Mazapan')->assertSee('Chia');
        expectNoInlineCode($response->getContent());

        $this->get(gestion('/admin/toppings?categoria=healthy'))->assertSee('Kiwi')->assertSee('Chia')->assertDontSee('Mazapan');
        $this->get(gestion('/admin/toppings?categoria=sweet'))->assertSee('Kiwi')->assertSee('Mazapan')->assertDontSee('Chia');
        $this->get(gestion('/admin/toppings?categoria=otra'))->assertSee('Mazapan')->assertSee('Chia');
    });

    it('creates a topping in both categories as a single row', function () {
        $this->get(gestion('/admin/toppings/crear'))->assertOk()->assertSee('Endulzados')->assertSee('Sanísimos');

        $this->post(gestion('/admin/toppings'), [
            'name' => 'Fresa', 'sort_order' => '1', 'is_active' => '1',
            'category_ids' => [$this->categories['sweet']->id, $this->categories['healthy']->id],
        ])->assertRedirect(route('admin.toppings.index'))->assertSessionHas('status', 'Se creó el topping Fresa.');

        expect(Topping::where('name', 'Fresa')->sole()->categories->pluck('code')->sort()->values()->all())->toBe(['healthy', 'sweet']);
    });

    it('changes the categories and deactivates a topping', function () {
        $topping = Topping::factory()->inCategories('sweet', 'healthy')->create(['name' => 'Kiwi']);

        $this->get(gestion("/admin/toppings/{$topping->id}/editar"))->assertOk()->assertSee('Editar Kiwi');
        $this->put(gestion("/admin/toppings/{$topping->id}"), [
            'name' => 'Kiwi', 'sort_order' => '0', 'is_active' => '0', 'category_ids' => [$this->categories['healthy']->id],
        ])->assertRedirect(route('admin.toppings.index'));

        expect($topping->fresh()->is_active)->toBeFalse()
            ->and($topping->categories()->pluck('code')->all())->toBe(['healthy']);
    });

    it('validates toppings', function (array $form, string $field) {
        Topping::factory()->inCategories('sweet')->create(['name' => 'Mazapán']);

        $this->post(gestion('/admin/toppings'), $form + ['name' => 'Nuevo', 'sort_order' => '1', 'category_ids' => [$this->categories['sweet']->id]])
            ->assertSessionHasErrors($field);
    })->with([
        'no category' => [['category_ids' => []], 'category_ids'],
        'unknown category' => [['category_ids' => [999999]], 'category_ids.0'],
        'taken name' => [['name' => 'MAZAPÁN'], 'name'],
        // The collation ignores accents, like the legacy duplicates without them.
        'taken name without accent' => [['name' => 'Mazapan'], 'name'],
        'missing name' => [['name' => ''], 'name'],
    ]);
});

describe('no deletion (CAT-05)', function () {
    it('has no delete routes', function () {
        $product = Product::factory()->create();
        $size = grande();
        $topping = Topping::factory()->create();

        $this->delete(gestion("/admin/productos/{$product->id}"))->assertStatus(405);
        $this->delete(gestion("/admin/tamanos/{$size->id}"))->assertStatus(405);
        $this->delete(gestion("/admin/toppings/{$topping->id}"))->assertStatus(405);
    });
});
