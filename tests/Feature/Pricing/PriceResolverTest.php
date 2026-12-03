<?php

use App\Enums\ToppingMode;
use App\Models\Branch;
use App\Models\BranchSizePrice;
use App\Models\BranchToppingCategoryPrice;
use App\Services\Pricing\Money;
use App\Services\Pricing\PriceResolver;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/*
 * PRE-01..03: effective price = branch override or base; included toppings global.
 */

beforeEach(function () {
    $this->categories = toppingCategories();
    $this->size = grande();
    $this->padel = Branch::factory()->create(['name' => 'Pádel']);
    $this->reforma = Branch::factory()->create(['name' => 'Reforma']);
    $this->resolver = app(PriceResolver::class);
});

function overrideSize($branch, $size, ToppingMode $mode, string $price): void
{
    BranchSizePrice::create(['branch_id' => $branch->id, 'size_price_id' => $size->priceFor($mode)->id, 'price' => $price]);
}

function overrideExtra($branch, $category, string $price): void
{
    BranchToppingCategoryPrice::create(['branch_id' => $branch->id, 'topping_category_id' => $category->id, 'extra_price' => $price]);
}

it('uses the base prices without overrides', function () {
    $quote = $this->resolver->quote($this->padel, $this->size, ToppingMode::Mixed, ['sweet' => 1, 'healthy' => 2]);

    expect($quote->unitPrice->toDecimal())->toBe('115.00')
        ->and($quote->includedToppings)->toBe(2)
        ->and($quote->extrasTotal->toDecimal())->toBe('40.00')
        ->and($quote->subtotal->toDecimal())->toBe('155.00');
});

it('uses the override of the branch and only of that branch', function () {
    overrideSize($this->padel, $this->size, ToppingMode::Sweet, '110.50');

    expect($this->resolver->quote($this->padel, $this->size, ToppingMode::Sweet)->unitPrice->toDecimal())->toBe('110.50')
        ->and($this->resolver->quote($this->reforma, $this->size, ToppingMode::Sweet)->unitPrice->toDecimal())->toBe('105.00')
        ->and($this->resolver->quote($this->padel, $this->size, ToppingMode::Healthy)->unitPrice->toDecimal())->toBe('115.00');
});

it('keeps the included toppings global even with an override', function () {
    overrideSize($this->padel, $this->size, ToppingMode::Sweet, '99.00');

    expect($this->resolver->quote($this->padel, $this->size, ToppingMode::Sweet)->includedToppings)->toBe(3);
});

it('uses the extra price override of the branch', function () {
    overrideExtra($this->padel, $this->categories['healthy'], '18.00');

    $padel = $this->resolver->quote($this->padel, $this->size, ToppingMode::Mixed, ['sweet' => 2, 'healthy' => 2]);
    $reforma = $this->resolver->quote($this->reforma, $this->size, ToppingMode::Mixed, ['sweet' => 2, 'healthy' => 2]);

    expect($padel->extrasTotal->toDecimal())->toBe('56.00')
        ->and($padel->subtotal->toDecimal())->toBe('171.00')
        ->and($reforma->extrasTotal->toDecimal())->toBe('50.00')
        ->and($reforma->subtotal->toDecimal())->toBe('165.00');
});

it('combines size and extra overrides', function () {
    overrideSize($this->padel, $this->size, ToppingMode::Healthy, '120.00');
    overrideExtra($this->padel, $this->categories['healthy'], '0.00');

    expect($this->resolver->quote($this->padel, $this->size, ToppingMode::Healthy, ['healthy' => 3])->subtotal->toDecimal())->toBe('120.00');
});

it('lists the effective extra prices of a branch', function () {
    overrideExtra($this->reforma, $this->categories['sweet'], '12.00');

    expect(array_map(fn (Money $m) => $m->toDecimal(), $this->resolver->extraPrices($this->reforma)))
        ->toBe(['sweet' => '12.00', 'healthy' => '15.00']);
});

it('refuses extras the mode does not allow', function () {
    expect(fn () => $this->resolver->quote($this->padel, $this->size, ToppingMode::None, ['sweet' => 1]))
        ->toThrow(InvalidArgumentException::class);
});

it('fails when the size has no price for the mode', function () {
    $this->size->priceFor(ToppingMode::Mixed)->delete();

    expect(fn () => $this->resolver->quote($this->padel, $this->size, ToppingMode::Mixed))
        ->toThrow(ModelNotFoundException::class);
});

it('builds the rows of the branch screen with base, override and effective', function () {
    overrideSize($this->padel, $this->size, ToppingMode::Sweet, '110.00');
    overrideSize($this->padel, $this->size, ToppingMode::Healthy, '115.00');
    overrideExtra($this->padel, $this->categories['sweet'], '11.00');

    $rows = collect($this->resolver->sizeRows($this->padel))->keyBy('label');

    expect($rows->keys()->all())->toBe(['Grande · Sin toppings', 'Grande · Endulzados', 'Grande · Sanísimos', 'Grande · Mixto'])
        ->and($rows['Grande · Endulzados'])
        ->base->toDecimal()->toBe('105.00')
        ->override->toDecimal()->toBe('110.00')
        ->includedToppings->toBe(3)
        ->and($rows['Grande · Endulzados']->effective()->toDecimal())->toBe('110.00')
        ->and($rows['Grande · Endulzados']->differs())->toBeTrue()
        // An override equal to the base is not a difference.
        ->and($rows['Grande · Sanísimos']->differs())->toBeFalse()
        ->and($rows['Grande · Mixto']->override)->toBeNull()
        ->and($rows['Grande · Mixto']->effective()->toDecimal())->toBe('115.00');

    $extras = $this->resolver->extraRows($this->padel);
    expect(array_keys($extras))->toBe(['sweet', 'healthy'])
        ->and($extras['sweet']->effective()->toDecimal())->toBe('11.00')
        ->and($extras['sweet']->differs())->toBeTrue()
        ->and($extras['healthy']->differs())->toBeFalse();
});
