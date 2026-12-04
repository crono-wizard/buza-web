<?php

use App\Data\CalculatedOrder;
use App\Data\PriceQuote;
use App\Enums\DiscountType;
use App\Enums\ToppingMode;
use App\Services\Pricing\DiscountCalculator;
use App\Services\Pricing\Money;

/*
 * POS-05 / HU-06 / arquitectura §7.2: discount rounded to whole pesos, prorated
 * with the remainder on the last line, staff cap.
 */

function m(string $amount): Money
{
    return Money::of($amount);
}

/** @return list<string> */
function decimals(array $amounts): array
{
    return array_map(fn (Money $money) => $money->toDecimal(), $amounts);
}

describe('total', function () {
    it('computes percentage discounts in whole pesos, half up', function (string $percent, string $subtotal, string $expected) {
        expect(DiscountCalculator::total(DiscountType::Percent, m($percent), m($subtotal))->toDecimal())->toBe($expected);
    })->with([
        'HU-06 CA1: 10 % de $185' => ['10', '185.00', '19.00'],
        '10 % de $180' => ['10', '180.00', '18.00'],
        '10 % de $184 = 18.4' => ['10', '184.00', '18.00'],
        '15 % de $95 = 14.25' => ['15', '95.00', '14.00'],
        '50 % de $95 = 47.5' => ['50', '95.00', '48.00'],
        '12.5 % de $200 = 25' => ['12.5', '200.00', '25.00'],
        '33.33 % de $100 = 33.33' => ['33.33', '100.00', '33.00'],
        '0 %' => ['0', '185.00', '0.00'],
        '100 %' => ['100', '185.00', '185.00'],
        '100 % with centavos' => ['100', '85.50', '85.50'],
        '1 % of $49 = 0.49' => ['1', '49.00', '0.00'],
        '1 % of $50 = 0.50' => ['1', '50.00', '1.00'],
    ]);

    it('computes amount discounts in whole pesos, half up', function (string $amount, string $subtotal, string $expected) {
        expect(DiscountCalculator::total(DiscountType::Amount, m($amount), m($subtotal))->toDecimal())->toBe($expected);
    })->with([
        ['20', '185.00', '20.00'],
        ['20.49', '185.00', '20.00'],
        ['20.50', '185.00', '21.00'],
        ['185', '185.00', '185.00'],
        ['85.50', '85.50', '85.50'],
        ['0', '85.00', '0.00'],
    ]);

    it('is zero without discount, whatever the value', function () {
        expect(DiscountCalculator::total(DiscountType::None, m('50'), m('100'))->toDecimal())->toBe('0.00');
    });

    it('refuses an amount above the subtotal (HU-06 CA3)', function () {
        expect(fn () => DiscountCalculator::total(DiscountType::Amount, m('185.01'), m('185.00')))
            ->toThrow(InvalidArgumentException::class, 'mayor al subtotal');
    });

    it('refuses percentages outside 0..100 and negative values', function (DiscountType $type, string $value) {
        expect(fn () => DiscountCalculator::total($type, m($value), m('100')))->toThrow(InvalidArgumentException::class);
    })->with([
        [DiscountType::Percent, '100.01'],
        [DiscountType::Percent, '-1'],
        [DiscountType::Amount, '-1'],
    ]);
});

describe('allocate', function () {
    it('prorates by line subtotal with the remainder on the last line', function (string $discount, array $lines, array $expected) {
        expect(decimals(DiscountCalculator::allocate(m($discount), array_map('m', $lines))))->toBe($expected);
    })->with([
        'HU-06: $19 over 85 + 100' => ['19', ['85', '100'], ['9.00', '10.00']],
        'one line' => ['19', ['185'], ['19.00']],
        'three equal lines' => ['10', ['85', '85', '85'], ['3.00', '3.00', '4.00']],
        'rounding up leaves less for the last line' => ['2', ['1', '1', '1'], ['1.00', '1.00', '0.00']],
        'half up per line' => ['5', ['50', '50'], ['3.00', '2.00']],
        'full discount' => ['185', ['85', '100'], ['85.00', '100.00']],
        'no discount' => ['0', ['85', '100'], ['0.00', '0.00']],
        'centavos stay on the last line' => ['85.50', ['40', '45.50'], ['40.00', '45.50']],
    ]);

    it('always adds up to the discount (HU-06 CA2)', function () {
        mt_srand(20261205);

        for ($i = 0; $i < 500; $i++) {
            $lines = array_map(fn () => Money::fromCents(mt_rand(1, 300) * 100 + (mt_rand(0, 3) === 0 ? mt_rand(0, 99) : 0)), range(1, mt_rand(1, 8)));
            $subtotal = array_reduce($lines, fn (Money $sum, Money $line) => $sum->plus($line), Money::zero());
            $discount = DiscountCalculator::total(DiscountType::Percent, Money::fromCents(mt_rand(0, 10000)), $subtotal);

            $shares = DiscountCalculator::allocate($discount, $lines);
            $sum = array_reduce($shares, fn (Money $sum, Money $share) => $sum->plus($share), Money::zero());

            expect($sum->cents)->toBe($discount->cents)
                ->and(count($shares))->toBe(count($lines));
            foreach (array_slice($shares, 0, -1) as $share) {
                expect($share->cents % 100)->toBe(0);
            }
        }
    });

    it('handles no lines', function () {
        expect(DiscountCalculator::allocate(m('10'), []))->toBe([]);
    });
});

describe('cap', function () {
    it('is the floor of the percentage in whole pesos', function (string $subtotal, int $cap, string $expected) {
        expect(DiscountCalculator::cap(m($subtotal), $cap)->toDecimal())->toBe($expected);
    })->with([
        ['185.00', 10, '18.00'],
        ['180.00', 10, '18.00'],
        ['199.99', 10, '19.00'],
        ['185.00', 0, '0.00'],
        ['185.00', 100, '185.00'],
    ]);
});

describe('order', function () {
    function quoteOf(string $unit, array $extras = []): PriceQuote
    {
        return PriceQuote::calculate(ToppingMode::Mixed, Money::of($unit), 2,
            ['sweet' => Money::of('10.00'), 'healthy' => Money::of('15.00')], $extras);
    }

    it('adds lines, prorates the discount and keeps every total consistent', function () {
        $order = CalculatedOrder::calculate(
            [quoteOf('95.00', ['sweet' => 1]), quoteOf('115.00', ['healthy' => 2]), quoteOf('75.00')],
            DiscountType::Percent,
            Money::of('10'),
        );

        // 105 + 145 + 75 = 325; 10 % = 32.5 → 33; 105/325×33 = 10.66 → 11; 145/325×33 = 14.72 → 15; last 7.
        expect($order->subtotal->toDecimal())->toBe('325.00')
            ->and($order->extrasTotal->toDecimal())->toBe('40.00')
            ->and($order->discount->toDecimal())->toBe('33.00')
            ->and($order->total->toDecimal())->toBe('292.00')
            ->and($order->itemsCount())->toBe(3)
            ->and(array_map(fn ($line) => [$line->subtotal->toDecimal(), $line->discount->toDecimal(), $line->total()->toDecimal()], $order->lines))
            ->toBe([['105.00', '11.00', '94.00'], ['145.00', '15.00', '130.00'], ['75.00', '7.00', '68.00']]);
    });

    it('has no discount by default', function () {
        $order = CalculatedOrder::calculate([quoteOf('95.00')]);

        expect($order->discountType)->toBe(DiscountType::None)
            ->and($order->discount->toDecimal())->toBe('0.00')
            ->and($order->total->toDecimal())->toBe('95.00');
    });

    it('ignores the value when there is no discount', function () {
        expect(CalculatedOrder::calculate([quoteOf('95.00')], DiscountType::None, Money::of('50'))->discountValue->toDecimal())->toBe('0.00');
    });
});

describe('money helpers', function () {
    it('divides rounding half up', function (int $cents, int $divisor, int $expected) {
        expect(Money::fromCents($cents)->dividedBy($divisor)->cents)->toBe($expected);
    })->with([[10000, 3, 3333], [20000, 3, 6667], [1, 2, 1], [0, 5, 0], [-10000, 3, -3333]]);

    it('refuses dividing by zero', function () {
        expect(fn () => Money::of('1')->dividedBy(0))->toThrow(InvalidArgumentException::class);
    });
});
