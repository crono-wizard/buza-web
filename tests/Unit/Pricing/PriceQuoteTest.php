<?php

use App\Data\PriceQuote;
use App\Enums\ToppingMode;
use App\Services\Pricing\Money;

/*
 * Price of one ice cream (PRE-01..03, arquitectura §7.2, legacy inventario §4.1):
 * subtotal = price of size × mode + Σ extras × effective extra price.
 */

function legacyExtraPrices(): array
{
    return ['sweet' => Money::of('10.00'), 'healthy' => Money::of('15.00')];
}

function quote(ToppingMode $mode, string $unit, int $included, array $extras = [], ?array $extraPrices = null): PriceQuote
{
    return PriceQuote::calculate($mode, Money::of($unit), $included, $extraPrices ?? legacyExtraPrices(), $extras);
}

it('reproduces the legacy prices', function (ToppingMode $mode, string $unit, int $included, array $extras, string $subtotal) {
    $quote = quote($mode, $unit, $included, $extras);

    expect($quote->subtotal->toDecimal())->toBe($subtotal);
})->with([
    'Chico sin toppings' => [ToppingMode::None, '75.00', 0, [], '75.00'],
    'Grande sin toppings' => [ToppingMode::None, '80.00', 0, [], '80.00'],
    'Chico endulzados' => [ToppingMode::Sweet, '85.00', 2, [], '85.00'],
    'Grande endulzados + 2 extras' => [ToppingMode::Sweet, '105.00', 3, ['sweet' => 2], '125.00'],
    'Chico sanísimos + 1 extra' => [ToppingMode::Healthy, '95.00', 2, ['healthy' => 1], '110.00'],
    'Grande mixto + 1 y 1' => [ToppingMode::Mixed, '115.00', 2, ['sweet' => 1, 'healthy' => 1], '140.00'],
    'Chico mixto + 3 endulzados' => [ToppingMode::Mixed, '95.00', 2, ['sweet' => 3], '125.00'],
]);

it('keeps the parts of the price', function () {
    $quote = quote(ToppingMode::Mixed, '115.00', 2, ['sweet' => 2, 'healthy' => 1]);

    expect($quote->mode)->toBe(ToppingMode::Mixed)
        ->and($quote->unitPrice->toDecimal())->toBe('115.00')
        ->and($quote->includedToppings)->toBe(2)
        ->and($quote->extras)->toBe(['sweet' => 2, 'healthy' => 1])
        ->and($quote->extrasTotal->toDecimal())->toBe('35.00')
        ->and($quote->subtotal->toDecimal())->toBe('150.00')
        ->and(array_map(fn (Money $m) => $m->toDecimal(), $quote->extraPrices))->toBe(['sweet' => '10.00', 'healthy' => '15.00']);
});

it('only exposes the extra prices of the categories the mode allows', function (ToppingMode $mode, array $codes) {
    expect(array_keys(quote($mode, '90.00', 2)->extraPrices))->toBe($codes);
})->with([
    [ToppingMode::None, []],
    [ToppingMode::Sweet, ['sweet', 'healthy']],
    [ToppingMode::Healthy, ['sweet', 'healthy']],
    [ToppingMode::Mixed, ['sweet', 'healthy']],
]);

it('uses the effective (overridden) extra prices it is given', function () {
    $quote = quote(ToppingMode::Healthy, '99.50', 2, ['healthy' => 3], ['sweet' => Money::of('12.00'), 'healthy' => Money::of('17.25')]);

    expect($quote->extrasTotal->toDecimal())->toBe('51.75')
        ->and($quote->subtotal->toDecimal())->toBe('151.25');
});

it('never includes toppings without toppings', function () {
    expect(quote(ToppingMode::None, '75.00', 3)->includedToppings)->toBe(0);
});

it('ignores zero counts', function () {
    $quote = quote(ToppingMode::Sweet, '85.00', 2, ['sweet' => 0, 'healthy' => 0]);

    expect($quote->extras)->toBe([])
        ->and($quote->extrasTotal->toDecimal())->toBe('0.00')
        ->and($quote->subtotal->toDecimal())->toBe('85.00');
});

it('refuses extras the mode does not allow', function (ToppingMode $mode, array $extras) {
    expect(fn () => quote($mode, '85.00', 2, $extras))->toThrow(InvalidArgumentException::class, 'no admite extras');
})->with([
    'sin toppings' => [ToppingMode::None, ['sweet' => 1]],
    'sin toppings, sanísimo' => [ToppingMode::None, ['healthy' => 1]],
    'categoría desconocida' => [ToppingMode::Mixed, ['salty' => 1]],
]);

it('charges extras of both categories in every mode with toppings (P-46)', function (ToppingMode $mode) {
    $quote = quote($mode, '85.00', 2, ['sweet' => 2, 'healthy' => 1]);

    expect($quote->extras)->toBe(['sweet' => 2, 'healthy' => 1])
        ->and($quote->extrasTotal->toDecimal())->toBe('35.00')
        ->and($quote->subtotal->toDecimal())->toBe('120.00');
})->with([ToppingMode::Sweet, ToppingMode::Healthy, ToppingMode::Mixed]);

it('refuses negative or non-integer counts', function (mixed $count) {
    expect(fn () => quote(ToppingMode::Sweet, '85.00', 2, ['sweet' => $count]))->toThrow(InvalidArgumentException::class, 'no válida');
})->with([-1, '2', 1.5]);

it('refuses an extra without a price', function () {
    expect(fn () => quote(ToppingMode::Sweet, '85.00', 2, ['sweet' => 1], ['healthy' => Money::of('15.00')]))
        ->toThrow(InvalidArgumentException::class, 'No hay precio');
});

it('handles free prices and centavos exactly', function () {
    $quote = quote(ToppingMode::Mixed, '0.00', 2, ['sweet' => 3, 'healthy' => 3], ['sweet' => Money::of('0.10'), 'healthy' => Money::of('0.20')]);

    expect($quote->subtotal->toDecimal())->toBe('0.90');
});
