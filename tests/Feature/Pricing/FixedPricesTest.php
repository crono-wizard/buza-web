<?php

use App\Actions\Pricing\ApplyBasePriceToAllBranches;
use App\Enums\ToppingMode;
use App\Models\Branch;
use App\Models\BranchProductPrice;
use App\Models\BranchSizePrice;
use App\Models\Product;
use App\Models\Size;
use App\Services\Pricing\Money;
use App\Services\Pricing\PriceResolver;
use App\Services\Sales\PosCatalog;
use Illuminate\Validation\ValidationException;

/*
 * PRE-07, PRE-08 (P-42): base price of fixed-price products (null = "Sin
 * precio"), branch overrides, "Aplicar precio base a todas" and the "Se vende"
 * checkbox of the price matrix.
 */

beforeEach(function () {
    $this->categories = toppingCategories();
    $this->size = grande();
    $this->padel = Branch::factory()->create(['name' => 'Pádel']);
    $this->reforma = Branch::factory()->create(['name' => 'Reforma']);
    $this->actingAs(adminUser());
});

/** The /admin/precios form as it is shown, with overrides. */
function fixedPricesForm(array $overrides = []): array
{
    $form = ['size_prices' => [], 'categories' => [], 'product_prices' => []];

    foreach (Size::with('prices')->get()->flatMap->prices as $price) {
        $form['size_prices'][$price->id] = ['sold' => '1', 'price' => $price->price, 'included_toppings' => $price->included_toppings];
    }
    foreach (test()->categories as $category) {
        $form['categories'][$category->id] = ['name' => $category->name, 'extra_price' => $category->extra_price];
    }

    return array_replace_recursive($form, $overrides);
}

describe('effective price (PriceResolver)', function () {
    it('uses the branch override, then the base, else none', function () {
        $brownie = fixedProduct('Brownie', '35.00');
        $cookie = fixedProduct('Galleta', null);
        BranchProductPrice::create(['branch_id' => $this->padel->id, 'product_id' => $brownie->id, 'price' => '38.00']);
        BranchProductPrice::create(['branch_id' => $this->padel->id, 'product_id' => $cookie->id, 'price' => '20.00']);
        $resolver = app(PriceResolver::class);

        expect($resolver->productPrice($this->padel, $brownie)->toDecimal())->toBe('38.00')
            ->and($resolver->productPrice($this->reforma, $brownie)->toDecimal())->toBe('35.00')
            ->and($resolver->productPrice($this->padel, $cookie)->toDecimal())->toBe('20.00')
            ->and($resolver->productPrice($this->reforma, $cookie))->toBeNull();
    });

    it('lists the fixed-price products of the branch with base and override', function () {
        fixedProduct('Americano', '30.00', 'Cafetería');
        $brownie = fixedProduct('Brownie', null);
        fixedProduct('Rol', '25.00', attributes: ['all_branches' => false]);
        BranchProductPrice::create(['branch_id' => $this->padel->id, 'product_id' => $brownie->id, 'price' => '35.00']);

        $rows = collect(app(PriceResolver::class)->productRows($this->padel));

        expect($rows->pluck('label')->all())->toBe(['Panadería · Brownie', 'Cafetería · Americano'])
            ->and($rows[0]->base)->toBeNull()->and($rows[0]->effective()->toDecimal())->toBe('35.00')->and($rows[0]->differs())->toBeTrue()
            ->and($rows[1]->effective()->toDecimal())->toBe('30.00')->and($rows[1]->differs())->toBeFalse();
    });
});

describe('base prices of fixed-price products (PRE-07)', function () {
    it('shows them in /admin/precios, "Sin precio" when empty', function () {
        fixedProduct('Brownie', null);
        fixedProduct('Americano', '30.00', 'Cafetería');

        $response = $this->get(gestion('/admin/precios'))->assertOk()
            ->assertSee('Productos con precio fijo')->assertSee('Panadería · Brownie')->assertSee('Sin precio')
            ->assertSee('value="30.00"', false)->assertSee('Se vende');

        expectNoInlineCode($response->getContent());
    });

    it('captures, changes and clears the base price, logging before and after', function () {
        $brownie = fixedProduct('Brownie', null);
        $coffee = fixedProduct('Americano', '30.00', 'Cafetería');

        $this->put(gestion('/admin/precios'), fixedPricesForm(['product_prices' => [$brownie->id => '35', $coffee->id => '']]))
            ->assertRedirect(route('admin.prices.edit'))->assertSessionHasNoErrors();

        expect($brownie->fresh()->price)->toBe('35.00')->and($coffee->fresh()->price)->toBeNull()
            ->and(latestActivity('prices.base_updated')->properties)->toBe([
                'before' => ['Panadería · Brownie' => ['price' => null], 'Cafetería · Americano' => ['price' => '30.00']],
                'after' => ['Panadería · Brownie' => ['price' => '35.00'], 'Cafetería · Americano' => ['price' => null]],
            ]);
    });

    it('rejects invalid prices', function (string $value) {
        $brownie = fixedProduct('Brownie', null);

        $this->put(gestion('/admin/precios'), fixedPricesForm(['product_prices' => [$brownie->id => $value]]))
            ->assertSessionHasErrors("product_prices.{$brownie->id}");
        expect($brownie->fresh()->price)->toBeNull();
    })->with(['-5', 'abc', '10.555']);

    it('ignores ice cream types', function () {
        $natural = Product::factory()->create(['name' => 'Natural']);

        $this->put(gestion('/admin/precios'), fixedPricesForm(['product_prices' => [$natural->id => '50']]));
        expect($natural->fresh()->price)->toBeNull();
    });
});

describe('branch overrides (PRE-08)', function () {
    it('sets and removes the override of a branch, logging it', function () {
        $brownie = fixedProduct('Brownie', '35.00');

        $this->get(gestion("/admin/precios/sucursales/{$this->padel->id}"))->assertOk()->assertSee('Panadería · Brownie');
        $this->put(gestion("/admin/precios/sucursales/{$this->padel->id}"), ['product_prices' => [$brownie->id => '38']])->assertSessionHasNoErrors();

        expect(BranchProductPrice::sole())->price->toBe('38.00')->branch_id->toBe($this->padel->id)
            ->and(latestActivity('prices.branch_updated')->properties)->toBe([
                'before' => ['Panadería · Brownie' => null], 'after' => ['Panadería · Brownie' => '38.00'],
            ]);

        // Equal to the base = use the base.
        $this->put(gestion("/admin/precios/sucursales/{$this->padel->id}"), ['product_prices' => [$brownie->id => '35.00']]);
        expect(BranchProductPrice::count())->toBe(0);
    });

    it('gives a price only in one branch to a product without base price', function () {
        $cookie = fixedProduct('Galleta', null);

        $response = $this->get(gestion("/admin/precios/sucursales/{$this->padel->id}"))->assertOk()->assertSee('Sin precio: no se vende');
        expectNoInlineCode($response->getContent());

        $this->put(gestion("/admin/precios/sucursales/{$this->padel->id}"), ['product_prices' => [$cookie->id => '20']]);

        $resolver = app(PriceResolver::class);
        expect($resolver->productPrice($this->padel, $cookie)->toDecimal())->toBe('20.00')
            ->and($resolver->productPrice($this->reforma, $cookie))->toBeNull();
    });

    it('hides the products not sold in the branch', function () {
        fixedProduct('Rol', '25.00', attributes: ['all_branches' => false])->branches()->attach($this->reforma);

        $this->get(gestion("/admin/precios/sucursales/{$this->padel->id}"))->assertOk()->assertDontSee('Panadería · Rol');
        $this->get(gestion("/admin/precios/sucursales/{$this->reforma->id}"))->assertOk()->assertSee('Panadería · Rol');
    });
});

describe('apply base price to all branches (PRE-05)', function () {
    it('removes the overrides of one product', function () {
        $brownie = fixedProduct('Brownie', '35.00');
        $rol = fixedProduct('Rol', '25.00');
        foreach ([$this->padel, $this->reforma] as $branch) {
            BranchProductPrice::create(['branch_id' => $branch->id, 'product_id' => $brownie->id, 'price' => '40.00']);
        }
        BranchProductPrice::create(['branch_id' => $this->padel->id, 'product_id' => $rol->id, 'price' => '30.00']);

        $this->get(gestion('/admin/precios'))->assertSee('Panadería · Brownie · 2 sucursales');
        $this->post(gestion('/admin/precios/aplicar-base'), ['product_id' => $brownie->id])
            ->assertSessionHas('status', 'Se aplicó el precio base en todas las sucursales (2 precios propios eliminados).');

        expect(BranchProductPrice::pluck('product_id')->all())->toBe([$rol->id])
            ->and(latestActivity('prices.base_applied')->properties)->toBe(['price' => 'Panadería · Brownie', 'overrides_removed' => 2]);
    });

    it('refuses a product without base price', function () {
        $cookie = fixedProduct('Galleta', null);
        BranchProductPrice::create(['branch_id' => $this->padel->id, 'product_id' => $cookie->id, 'price' => '20.00']);

        expect(fn () => app(ApplyBasePriceToAllBranches::class)->handle(product: $cookie))->toThrow(ValidationException::class);
        $this->get(gestion('/admin/precios'))->assertSee('Sin precio base: captúralo para poder aplicarlo.');
        $this->post(gestion('/admin/precios/aplicar-base'), ['product_id' => $cookie->id])->assertSessionHasErrors('product_id');

        expect(BranchProductPrice::count())->toBe(1);
    });

    it('keeps the overrides of products without base price when applying everything', function () {
        $cookie = fixedProduct('Galleta', null);
        $brownie = fixedProduct('Brownie', '35.00');
        BranchProductPrice::create(['branch_id' => $this->padel->id, 'product_id' => $cookie->id, 'price' => '20.00']);
        BranchProductPrice::create(['branch_id' => $this->padel->id, 'product_id' => $brownie->id, 'price' => '40.00']);

        expect(app(ApplyBasePriceToAllBranches::class)->handle())->toBe(1)
            ->and(BranchProductPrice::pluck('product_id')->all())->toBe([$cookie->id]);
    });
});

describe('"Se vende" in the price matrix (P-42)', function () {
    it('stops selling a mode: deletes its price and branch overrides, logging it', function () {
        $healthy = $this->size->priceFor(ToppingMode::Healthy);
        BranchSizePrice::create(['branch_id' => $this->padel->id, 'size_price_id' => $healthy->id, 'price' => '120.00']);

        $this->put(gestion('/admin/precios'), fixedPricesForm(['size_prices' => [$healthy->id => ['sold' => '0']]]))->assertSessionHasNoErrors();

        expect($this->size->prices()->pluck('topping_mode')->all())->not->toContain(ToppingMode::Healthy)
            ->and(BranchSizePrice::count())->toBe(0)
            ->and(latestActivity('prices.base_updated')->properties)->toBe([
                'before' => ['Grande · Sanísimos' => ['sold' => true, 'price' => '115.00', 'included_toppings' => 2]],
                'after' => ['Grande · Sanísimos' => ['sold' => false]],
            ]);
    });

    it('starts selling a mode again with its price', function () {
        $this->size->priceFor(ToppingMode::Mixed)->delete();

        $this->get(gestion('/admin/precios'))->assertSee('name="new_prices['.$this->size->id.'][mixed][sold]"', false);
        $this->put(gestion('/admin/precios'), fixedPricesForm([
            'new_prices' => [$this->size->id => ['mixed' => ['sold' => '1', 'price' => '120', 'included_toppings' => '2']]],
        ]))->assertSessionHasNoErrors();

        $mixed = $this->size->prices()->where('topping_mode', ToppingMode::Mixed)->sole();
        expect($mixed->money()->toDecimal())->toBe('120.00')->and($mixed->included_toppings)->toBe(2)
            ->and(latestActivity('prices.base_updated')->properties)->toBe([
                'before' => ['Grande · Mixto' => ['sold' => false]],
                'after' => ['Grande · Mixto' => ['sold' => true, 'price' => '120.00', 'included_toppings' => 2]],
            ]);
    });

    it('needs a price for a mode that starts being sold', function () {
        $this->size->priceFor(ToppingMode::Mixed)->delete();

        $this->put(gestion('/admin/precios'), fixedPricesForm([
            'new_prices' => [$this->size->id => ['mixed' => ['sold' => '1', 'price' => '']]],
        ]))->assertSessionHasErrors("new_prices.{$this->size->id}.mixed.price");
    });

    it('keeps at least one mode sold per size', function () {
        $off = $this->size->prices->mapWithKeys(fn ($price) => [$price->id => ['sold' => '0']])->all();

        $this->put(gestion('/admin/precios'), fixedPricesForm(['size_prices' => $off]))->assertSessionHasErrors('size_prices');
        expect($this->size->prices()->count())->toBe(4);
    });

    it('asks for confirmation before removing a mode (data attribute, no inline code)', function () {
        $html = $this->get(gestion('/admin/precios'))->assertOk()
            ->assertSee('x-data="basePricesForm"', false)->assertSee('data-was-sold', false)->getContent();

        expectNoInlineCode($html);
    });

    it('lets the POS sell only the modes left', function () {
        $this->size->priceFor(ToppingMode::Healthy)->delete();

        $catalog = app(PosCatalog::class)->forBranch($this->padel);
        expect(array_keys($catalog['sizes'][0]['prices']->all()))->toBe(['none', 'sweet', 'mixed']);
    });
});

it('never stores floats: prices go through Money', function () {
    $brownie = fixedProduct('Brownie', null);

    $this->put(gestion('/admin/precios'), fixedPricesForm(['product_prices' => [$brownie->id => '35.5']]));

    expect($brownie->fresh()->price)->toBe('35.50')->and($brownie->fresh()->money())->toEqual(Money::of('35.50'));
});
