<?php

use App\Services\Pricing\Money;

/*
 * Money in whole cents, never float (CLAUDE.md: dinero en DECIMAL(10,2)).
 */

it('parses decimal strings and ints', function (string|int $input, int $cents) {
    expect(Money::of($input)->cents)->toBe($cents);
})->with([
    ['85', 8500],
    ['85.5', 8550],
    ['85.50', 8550],
    ['85.05', 8505],
    ['0', 0],
    ['0.01', 1],
    ['-3.10', -310],
    [' 12.30 ', 1230],
    [115, 11500],
    ['99999999.99', 9999999999],
]);

it('rejects anything that is not a two-decimal amount', function (string $input) {
    expect(fn () => Money::of($input))->toThrow(InvalidArgumentException::class);
})->with(['', 'abc', '1.234', '1,000.00', '1e3', '.5', '5.', '--1', '$10']);

it('formats for the database and for screens', function (int $cents, string $decimal, string $formatted) {
    $money = Money::fromCents($cents);

    expect($money->toDecimal())->toBe($decimal)
        ->and((string) $money)->toBe($decimal)
        ->and($money->format())->toBe($formatted);
})->with([
    [0, '0.00', '$0.00'],
    [5, '0.05', '$0.05'],
    [8550, '85.50', '$85.50'],
    [108500, '1085.00', '$1,085.00'],
    [-310, '-3.10', '-$3.10'],
]);

it('adds, subtracts and multiplies exactly', function () {
    // 0.1 + 0.2 is the classic float trap.
    expect(Money::of('0.10')->plus(Money::of('0.20'))->toDecimal())->toBe('0.30')
        ->and(Money::of('115.00')->minus(Money::of('15.50'))->toDecimal())->toBe('99.50')
        ->and(Money::of('15.00')->times(3)->toDecimal())->toBe('45.00')
        ->and(Money::of('10.00')->times(0)->toDecimal())->toBe('0.00')
        ->and(Money::of('1.00')->minus(Money::of('1.01'))->isNegative())->toBeTrue();
});

it('compares by value', function () {
    expect(Money::of('85')->equals(Money::of('85.00')))->toBeTrue()
        ->and(Money::of('85')->equals(Money::of('85.01')))->toBeFalse()
        ->and(Money::of('10')->compare(Money::of('9.99')))->toBe(1)
        ->and(Money::of('10')->compare(Money::of('10')))->toBe(0)
        ->and(Money::of('9.99')->compare(Money::of('10')))->toBe(-1)
        ->and(Money::zero()->cents)->toBe(0);
});

it('is immutable', function () {
    $price = Money::of('10.00');
    $price->plus(Money::of('5.00'));

    expect($price->toDecimal())->toBe('10.00');
});
