<?php

use App\Enums\ToppingMode;
use App\Models\Branch;
use App\Models\BranchSizePrice;
use App\Models\BranchToppingCategoryPrice;
use App\Models\Size;

/*
 * PRE-01..05: base matrix, extras, branch overrides and "Aplicar precio base a todas".
 */

beforeEach(function () {
    $this->categories = toppingCategories();
    $this->size = grande();
    $this->padel = Branch::factory()->create(['name' => 'Pádel']);
    $this->reforma = Branch::factory()->create(['name' => 'Reforma']);
    $this->actingAs(adminUser());
});

function basePricesForm(Size $size, array $categories, array $overrides = []): array
{
    $form = ['size_prices' => [], 'categories' => []];

    foreach ($size->prices as $price) {
        $form['size_prices'][$price->id] = ['price' => $price->price, 'included_toppings' => $price->included_toppings];
    }

    foreach ($categories as $category) {
        $form['categories'][$category->id] = ['name' => $category->name, 'extra_price' => $category->extra_price];
    }

    return array_replace_recursive($form, $overrides);
}

describe('base prices (PRE-01, PRE-02)', function () {
    it('shows the matrix and the extras', function () {
        $response = $this->get(gestion('/admin/precios'))->assertOk()
            ->assertSee('Precios base')
            ->assertSee('Grande')->assertSee('Mixto')->assertSee('Sanísimos')
            ->assertSee('value="105.00"', false)
            ->assertSee('Endulzados')->assertSee('value="10.00"', false)
            ->assertSee('Ninguna sucursal tiene precios propios');

        expectNoInlineCode($response->getContent());
    });

    it('saves prices, included toppings and extras', function () {
        $sweet = $this->size->priceFor(ToppingMode::Sweet);

        $this->put(gestion('/admin/precios'), basePricesForm($this->size, $this->categories->all(), [
            'size_prices' => [$sweet->id => ['price' => '108.5', 'included_toppings' => 4]],
            'categories' => [$this->categories['healthy']->id => ['name' => 'Sanísimos', 'extra_price' => '16']],
        ]))->assertRedirect(route('admin.prices.edit'))->assertSessionHas('status', 'Se guardaron los precios base.');

        expect($sweet->fresh())->price->toBe('108.50')->included_toppings->toBe(4)
            ->and($this->categories['healthy']->fresh()->extra_price)->toBe('16.00');
    });

    it('never includes toppings without toppings', function () {
        $none = $this->size->priceFor(ToppingMode::None);

        $this->put(gestion('/admin/precios'), basePricesForm($this->size, $this->categories->all(), [
            'size_prices' => [$none->id => ['price' => '80.00', 'included_toppings' => 3]],
        ]))->assertSessionHasNoErrors();

        expect($none->fresh()->included_toppings)->toBe(0);
    });

    it('keeps the branch overrides when the base changes', function () {
        $sweet = $this->size->priceFor(ToppingMode::Sweet);
        BranchSizePrice::create(['branch_id' => $this->padel->id, 'size_price_id' => $sweet->id, 'price' => '99.00']);

        $this->put(gestion('/admin/precios'), basePricesForm($this->size, $this->categories->all(), [
            'size_prices' => [$sweet->id => ['price' => '120.00']],
        ]));

        expect(BranchSizePrice::sole()->price)->toBe('99.00');
    });

    it('validates amounts', function (string $value) {
        $sweet = $this->size->priceFor(ToppingMode::Sweet);

        $this->put(gestion('/admin/precios'), basePricesForm($this->size, $this->categories->all(), [
            'size_prices' => [$sweet->id => ['price' => $value]],
        ]))->assertSessionHasErrors("size_prices.{$sweet->id}.price");

        expect($sweet->fresh()->price)->toBe('105.00');
    })->with(['-1', 'abc', '10.555', '1,000', '', '123456789', '+5', '.5']);

    it('validates the included toppings and the extras', function (array $overrides, string $error) {
        $sweet = $this->size->priceFor(ToppingMode::Sweet);
        $overrides = json_decode(str_replace(['SWEET', 'HEALTHY'], [$sweet->id, $this->categories['healthy']->id], json_encode($overrides)), true);

        $this->put(gestion('/admin/precios'), basePricesForm($this->size, $this->categories->all(), $overrides))
            ->assertSessionHasErrors(str_replace(['SWEET', 'HEALTHY'], [$sweet->id, $this->categories['healthy']->id], $error));
    })->with([
        'too many included' => [['size_prices' => ['SWEET' => ['included_toppings' => 11]]], 'size_prices.SWEET.included_toppings'],
        'negative included' => [['size_prices' => ['SWEET' => ['included_toppings' => -1]]], 'size_prices.SWEET.included_toppings'],
        'extra price' => [['categories' => ['HEALTHY' => ['extra_price' => 'quince']]], 'categories.HEALTHY.extra_price'],
        'category name' => [['categories' => ['HEALTHY' => ['name' => '']]], 'categories.HEALTHY.name'],
    ]);
});

describe('branch prices (PRE-03, PRE-04)', function () {
    it('shows base, override and effective price, highlighting differences', function () {
        BranchSizePrice::create(['branch_id' => $this->padel->id, 'size_price_id' => $this->size->priceFor(ToppingMode::Sweet)->id, 'price' => '110.00']);

        $response = $this->get(gestion("/admin/precios/sucursales/{$this->padel->id}"))->assertOk()
            ->assertSee('Precios de Pádel')
            ->assertSee('Grande · Endulzados')
            ->assertSee('$105.00')->assertSee('value="110.00"', false)->assertSee('$110.00')
            ->assertSee('Propio');

        // Only the overridden row is highlighted (the intro text also shows the "Propio" label).
        expect(substr_count($response->getContent(), '<tr class="border-b border-slate-100 bg-amber-50">'))->toBe(1);
        expectNoInlineCode($response->getContent());
    });

    it('saves overrides; empty or equal to the base means no override', function () {
        $sweet = $this->size->priceFor(ToppingMode::Sweet);
        $healthy = $this->size->priceFor(ToppingMode::Healthy);
        $mixed = $this->size->priceFor(ToppingMode::Mixed);
        BranchSizePrice::create(['branch_id' => $this->padel->id, 'size_price_id' => $mixed->id, 'price' => '130.00']);

        $this->put(gestion("/admin/precios/sucursales/{$this->padel->id}"), [
            'size_prices' => [$sweet->id => '110', $healthy->id => '115.00', $mixed->id => ''],
            'extra_prices' => [$this->categories['sweet']->id => '12.50', $this->categories['healthy']->id => ''],
        ])->assertRedirect(route('admin.branch-prices.edit', $this->padel))->assertSessionHas('status', 'Se guardaron los precios de Pádel.');

        expect(BranchSizePrice::where('branch_id', $this->padel->id)->pluck('price', 'size_price_id')->all())->toBe([$sweet->id => '110.00'])
            ->and(BranchToppingCategoryPrice::where('branch_id', $this->padel->id)->sole()->extra_price)->toBe('12.50');
    });

    it('updates an existing override', function () {
        $sweet = $this->size->priceFor(ToppingMode::Sweet);
        BranchSizePrice::create(['branch_id' => $this->padel->id, 'size_price_id' => $sweet->id, 'price' => '110.00']);

        $this->put(gestion("/admin/precios/sucursales/{$this->padel->id}"), ['size_prices' => [$sweet->id => '111.00']]);

        expect(BranchSizePrice::sole()->price)->toBe('111.00');
    });

    it('does not touch the other branches', function () {
        $sweet = $this->size->priceFor(ToppingMode::Sweet);
        BranchSizePrice::create(['branch_id' => $this->reforma->id, 'size_price_id' => $sweet->id, 'price' => '90.00']);

        $this->put(gestion("/admin/precios/sucursales/{$this->padel->id}"), ['size_prices' => [$sweet->id => '']]);

        expect(BranchSizePrice::where('branch_id', $this->reforma->id)->sole()->price)->toBe('90.00');
    });

    it('validates the overrides', function () {
        $sweet = $this->size->priceFor(ToppingMode::Sweet);

        $this->put(gestion("/admin/precios/sucursales/{$this->padel->id}"), ['size_prices' => [$sweet->id => '-5']])
            ->assertSessionHasErrors("size_prices.{$sweet->id}");

        expect(BranchSizePrice::count())->toBe(0);
    });

    it('links every branch from the base screen', function () {
        $this->get(gestion('/admin/precios'))
            ->assertSee('href="'.route('admin.branch-prices.edit', $this->padel).'"', false)
            ->assertSee('href="'.route('admin.branch-prices.edit', $this->reforma).'"', false);
    });
});

describe('apply base price to all branches (PRE-05)', function () {
    beforeEach(function () {
        $this->sweet = $this->size->priceFor(ToppingMode::Sweet);
        $this->mixed = $this->size->priceFor(ToppingMode::Mixed);

        foreach ([$this->padel, $this->reforma] as $branch) {
            BranchSizePrice::create(['branch_id' => $branch->id, 'size_price_id' => $this->sweet->id, 'price' => '100.00']);
            BranchToppingCategoryPrice::create(['branch_id' => $branch->id, 'topping_category_id' => $this->categories['sweet']->id, 'extra_price' => '12.00']);
        }
        BranchSizePrice::create(['branch_id' => $this->padel->id, 'size_price_id' => $this->mixed->id, 'price' => '120.00']);
    });

    it('lists the overridden prices with a confirmation', function () {
        $response = $this->get(gestion('/admin/precios'))
            ->assertSee('Grande · Endulzados · 2 sucursales')
            ->assertSee('Grande · Mixto · 1 sucursal')
            ->assertSee('Extra Endulzados · 2 sucursales')
            ->assertSee('data-confirm="¿Aplicar el precio base de Grande · Endulzados en todas las sucursales?"', false)
            ->assertSee('x-data="confirmSubmit"', false);

        expectNoInlineCode($response->getContent());
    });

    it('removes the overrides of one price in every branch', function () {
        $this->post(gestion('/admin/precios/aplicar-base'), ['size_price_id' => $this->sweet->id])
            ->assertRedirect(route('admin.prices.edit'))
            ->assertSessionHas('status', 'Se aplicó el precio base en todas las sucursales (2 precios propios eliminados).');

        expect(BranchSizePrice::pluck('size_price_id')->all())->toBe([$this->mixed->id])
            ->and(BranchToppingCategoryPrice::count())->toBe(2);
    });

    it('removes the overrides of one extra price', function () {
        $this->post(gestion('/admin/precios/aplicar-base'), ['topping_category_id' => $this->categories['sweet']->id]);

        expect(BranchToppingCategoryPrice::count())->toBe(0)
            ->and(BranchSizePrice::count())->toBe(3);
    });

    it('removes every override', function () {
        $this->post(gestion('/admin/precios/aplicar-base'))
            ->assertSessionHas('status', 'Se aplicó el precio base en todas las sucursales (5 precios propios eliminados).');

        expect(BranchSizePrice::count())->toBe(0)->and(BranchToppingCategoryPrice::count())->toBe(0);
    });

    it('says so when there was nothing to remove', function () {
        $this->post(gestion('/admin/precios/aplicar-base'), ['size_price_id' => $this->size->priceFor(ToppingMode::None)->id])
            ->assertSessionHas('status', 'Ninguna sucursal tenía precios propios: ya usan el precio base.');
    });

    it('refuses an unknown price or both at once', function (array $form, string $error) {
        $form = array_map(fn ($v) => $v === 'SWEET' ? $this->sweet->id : ($v === 'CAT' ? $this->categories['sweet']->id : $v), $form);

        $this->post(gestion('/admin/precios/aplicar-base'), $form)->assertSessionHasErrors($error);

        expect(BranchSizePrice::count())->toBe(3);
    })->with([
        'unknown price' => [['size_price_id' => 999999], 'size_price_id'],
        'both' => [['size_price_id' => 'SWEET', 'topping_category_id' => 'CAT'], 'size_price_id'],
    ]);
});
