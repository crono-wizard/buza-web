<?php

namespace App\Services\Pricing;

use InvalidArgumentException;

/**
 * An amount of money in whole cents. Never a float: it is built from the
 * DECIMAL(10,2) strings of the database or the validated form, and goes back
 * as a "123.45" string. All money arithmetic of the app goes through here.
 */
final readonly class Money
{
    private function __construct(public int $cents) {}

    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    /**
     * "85", "85.5", "85.50", "-3.10" (and ints) → Money. Anything else (floats,
     * more than two decimals, thousands separators) is rejected.
     */
    public static function of(string|int $amount): self
    {
        if (is_int($amount)) {
            return new self($amount * 100);
        }

        if (preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', trim($amount), $parts) !== 1) {
            throw new InvalidArgumentException("Importe no válido: {$amount}");
        }

        $cents = (int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '0', 2, '0');

        return new self($parts[1] === '-' ? -$cents : $cents);
    }

    public function plus(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function minus(self $other): self
    {
        return new self($this->cents - $other->cents);
    }

    public function times(int $factor): self
    {
        return new self($this->cents * $factor);
    }

    /** Divided by a positive integer, rounded half up to cents (average ticket). */
    public function dividedBy(int $divisor): self
    {
        if ($divisor <= 0) {
            throw new InvalidArgumentException('El divisor debe ser positivo.');
        }

        $sign = $this->cents < 0 ? -1 : 1;

        return new self($sign * intdiv(2 * abs($this->cents) + $divisor, 2 * $divisor));
    }

    public function min(self $other): self
    {
        return $this->cents <= $other->cents ? $this : $other;
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    public function isPositive(): bool
    {
        return $this->cents > 0;
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    public function compare(self $other): int
    {
        return $this->cents <=> $other->cents;
    }

    public function isNegative(): bool
    {
        return $this->cents < 0;
    }

    /** "85.00": for DECIMAL columns and form values. */
    public function toDecimal(): string
    {
        $abs = abs($this->cents);

        return ($this->cents < 0 ? '-' : '').intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /** "$1,085.00": for screens and tickets. */
    public function format(): string
    {
        $abs = abs($this->cents);

        return ($this->cents < 0 ? '-' : '').'$'.number_format(intdiv($abs, 100)).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /** format() of a Money or a DECIMAL column value, for views (@money). */
    public static function display(self|string|int|null $amount): string
    {
        return ($amount instanceof self ? $amount : self::of($amount ?? 0))->format();
    }

    public function __toString(): string
    {
        return $this->toDecimal();
    }
}
