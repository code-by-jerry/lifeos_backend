<?php

declare(strict_types=1);

use App\Support\Money;

test('adds and subtracts integer paise without float drift', function (): void {
    $a = Money::fromPaise(10);   // ₹0.10
    $b = Money::fromPaise(20);   // ₹0.20

    expect($a->add($b)->paise)->toBe(30)
        ->and($b->subtract($a)->paise)->toBe(10);
});

test('multiplies by basis points with half-up rounding', function (): void {
    // ₹100.00 * 12.50% = ₹12.50 (1250 paise)
    expect(Money::fromPaise(10_000)->multiplyByBps(1250)->paise)->toBe(1250);

    // 100 paise * 0.50% (50 bps) = 0.5 paise -> rounds half-up to 1 paise
    expect(Money::fromPaise(100)->multiplyByBps(50)->paise)->toBe(1);

    // 100 paise * 0.49% (49 bps) = 0.49 paise -> rounds down to 0 paise
    expect(Money::fromPaise(100)->multiplyByBps(49)->paise)->toBe(0);
});

test('allocates remainder paise evenly across first shares', function (): void {
    $shares = Money::fromPaise(100)->allocate(3);

    expect(array_map(fn (Money $m): int => $m->paise, $shares))->toBe([34, 33, 33]);
});

test('rejects invalid denominator or allocation parts', function (): void {
    expect(fn () => Money::fromPaise(100)->multiplyAndDivide(1, 0))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => Money::fromPaise(100)->allocate(0))
        ->toThrow(InvalidArgumentException::class);
});
