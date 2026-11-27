<?php

use App\Services\Payments\Money;

it('parses decimal gateways amounts into kobo', function () {
    expect(Money::toKobo('250.00'))->toBe(25000)
        ->and(Money::toKobo('250'))->toBe(25000)
        ->and(Money::toKobo('600.50'))->toBe(60050)
        ->and(Money::toKobo('0.50'))->toBe(50)
        ->and(Money::toKobo('0.05'))->toBe(5)
        ->and(Money::toKobo(250))->toBe(25000);
});

it('rejects amounts it cannot read exactly', function () {
    expect(Money::toKobo('250.001'))->toBeNull()
        ->and(Money::toKobo('1,000.00'))->toBeNull()
        ->and(Money::toKobo('free'))->toBeNull()
        ->and(Money::toKobo(''))->toBeNull()
        ->and(Money::toKobo(null))->toBeNull()
        ->and(Money::toKobo(['250.00']))->toBeNull();
});

it('renders kobo as the decimal string Bachs expects', function () {
    expect(Money::toDecimal(25000))->toBe('250.00')
        ->and(Money::toDecimal(60050))->toBe('600.50')
        ->and(Money::toDecimal(5))->toBe('0.05')
        ->and(Money::toDecimal(0))->toBe('0.00');
});
