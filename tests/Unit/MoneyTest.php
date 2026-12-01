<?php

use App\Support\Money;

test('decimal strings convert to integer minor units without float drift', function (string $input, int $minor) {
    expect(Money::toMinor($input))->toBe($minor);
})->with([
    ['0.1', 10],
    ['0.10', 10],
    ['1250.5', 125050],
    ['19.99', 1999],
    ['-3.07', -307],
    ['1000000.01', 100000001],
]);

test('invalid monetary strings are rejected', function (string $input) {
    Money::toMinor($input);
})->with(['1.234', 'abc', '1,000'])->throws(InvalidArgumentException::class);

test('minor units render back to exact decimal strings', function () {
    expect(Money::toDecimal(100000001))->toBe('1000000.01')
        ->and(Money::toDecimal(-307))->toBe('-3.07')
        ->and(Money::toDecimal(5))->toBe('0.05');
});

test('mulDiv rounds half up using integer arithmetic', function () {
    expect(Money::mulDiv(1000001, 1, 3))->toBe(333334)
        ->and(Money::mulDiv(10, 1, 4))->toBe(3)
        ->and(Money::mulDiv(-10, 1, 4))->toBe(-3)
        ->and(Money::mulDiv(4650000, 4, 60))->toBe(310000);
});

test('summing many prorated parts stays exact where floats would drift', function () {
    $total = 0;
    $float = 0.0;

    for ($i = 0; $i < 10; $i++) {
        $total += Money::toMinor('0.10');
        $float += 0.1;
    }

    expect($total)->toBe(100)
        ->and($float === 1.0)->toBeFalse();
});

test('basis point percentages are applied exactly', function () {
    expect(Money::percentToBps('12.5'))->toBe(1250)
        ->and(Money::percentage(3000000, 5000))->toBe(1500000)
        ->and(Money::bpsToPercent(1250))->toBe('12.5');
});
