<?php

use App\Support\Csv;
use App\Support\Money;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;

it('reads and writes money without rounding errors', function () {
    expect(Money::parse('1,500.5'))->toBe(150050)->and(Money::parse('₱0.29'))->toBe(29)->and(Money::parse('19.99'))->toBe(1999)
        ->and(Money::parse('-5'))->toBeNull()->and(Money::parse('1.234'))->toBeNull()->and(Money::parse('abc'))->toBeNull()
        ->and(Money::peso(326000))->toBe('₱3,260.00')->and(Money::decimal(5))->toBe('0.05');
});

it('skips weekends and holidays', function () {
    // Friday Jan 8 2027 plus 1 working day is Monday. Dec 29 2026 plus 1 skips Dec 30, 31, Jan 1, and the weekend.
    expect(WorkingDays::add(CarbonImmutable::parse('2027-01-08'), 1)->toDateString())->toBe('2027-01-11')
        ->and(WorkingDays::add(CarbonImmutable::parse('2026-12-29'), 1)->toDateString())->toBe('2027-01-04');
});

it('stops spreadsheet formulas', function () {
    expect(Csv::safe('=1+1'))->toBe("'=1+1")->and(Csv::safe('@x'))->toBe("'@x")->and(Csv::safe('TZ-1'))->toBe('TZ-1');
});
