<?php

use App\Support\Money;
use App\Support\SqlLike;

test('money helper formats currencies and handles negative values accurately in integer minor units', function () {
    expect(Money::format(0))->toBe('$0.00')
        ->and(Money::format(4999, 'usd'))->toBe('$49.99')
        ->and(Money::format(125000, 'BDT'))->toBe('৳1,250.00')
        ->and(Money::format(1950, 'EUR'))->toBe('€19.50')
        ->and(Money::format(-505, 'GBP'))->toBe('-£5.05')
        ->and(Money::formatWithCode(9900, 'bdt'))->toBe('৳99.00 BDT');
});

test('money helper parses decimal currency strings into non-negative integer cents', function () {
    expect(Money::parseToCents('49.95'))->toBe(4995)
        ->and(Money::parseToCents('$1,250.50'))->toBe(125050)
        ->and(Money::parseToCents('invalid'))->toBe(0)
        ->and(Money::parseToCents(''))->toBe(0);
});

test('sql like helper escapes wildcard metacharacters safely', function () {
    expect(SqlLike::escape('100%_test\\path'))->toBe('100\\%\\_test\\\\path')
        ->and(SqlLike::escape('laravel'))->toBe('laravel');
});
