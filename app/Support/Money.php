<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final readonly class Money
{
    public const int MAX_PAISE = 999_999_999_999_99; // ₹99,999,999,999.99

    private function __construct(
        public int $paise,
    ) {}

    public static function fromPaise(int $paise): self
    {
        return new self($paise);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function add(self $other): self
    {
        return new self($this->paise + $other->paise);
    }

    public function subtract(self $other): self
    {
        return new self($this->paise - $other->paise);
    }

    /**
     * Multiply by a basis-points value (e.g. 1250 = 12.50%) using half-up rounding.
     */
    public function multiplyByBps(int $basisPoints): self
    {
        return $this->multiplyAndDivide($basisPoints, 10_000);
    }

    /**
     * Multiply by an integer numerator and divide by a positive integer denominator
     * using integer arithmetic with half-up rounding (away from zero).
     */
    public function multiplyAndDivide(int $numerator, int $denominator): self
    {
        if ($denominator <= 0) {
            throw new InvalidArgumentException('Denominator must be greater than zero.');
        }

        $product = $this->paise * $numerator;
        $quotient = intdiv($product, $denominator);
        $remainder = $product % $denominator;

        if (abs($remainder) * 2 >= $denominator) {
            $quotient += $product >= 0 ? 1 : -1;
        }

        return new self($quotient);
    }

    /**
     * Allocate this amount across $parts equal shares, distributing any remainder paise
     * across the first shares so the sum always equals the original amount.
     *
     * @return list<self>
     */
    public function allocate(int $parts): array
    {
        if ($parts <= 0) {
            throw new InvalidArgumentException('Parts must be greater than zero.');
        }

        $base = intdiv($this->paise, $parts);
        $remainder = $this->paise - ($base * $parts);
        $step = $remainder >= 0 ? 1 : -1;
        $remaining = abs($remainder);

        $shares = [];
        for ($i = 0; $i < $parts; $i++) {
            $extra = $i < $remaining ? $step : 0;
            $shares[] = new self($base + $extra);
        }

        return $shares;
    }

    public function isPositive(): bool
    {
        return $this->paise > 0;
    }

    public function isZero(): bool
    {
        return $this->paise === 0;
    }

    public function isNegative(): bool
    {
        return $this->paise < 0;
    }

    public function equals(self $other): bool
    {
        return $this->paise === $other->paise;
    }
}
