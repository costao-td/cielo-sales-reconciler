<?php

use App\Cielo\BusinessDay;
use Carbon\CarbonImmutable;

// Casos de test_business_day_rollover_at_6am (5588ba1:tests/test_app.py#L52).
it('R-10 o dia operacional vira às 06:00', function (string $moment, string $expected) {
    expect(BusinessDay::for(new CarbonImmutable($moment)))->toBe($expected);
})->with([
    'tarde' => ['2026-12-14 14:00', '2026-12-14'],
    'depois da meia-noite' => ['2026-12-15 00:30', '2026-12-14'],
    'último minuto' => ['2026-12-15 05:59', '2026-12-14'],
    'virada' => ['2026-12-15 06:00', '2026-12-15'],
]);

it('R-10 o dia operacional começa às 06:00 do dia certo', function () {
    expect(BusinessDay::startOf(new CarbonImmutable('2026-12-16 05:30'))->format('Y-m-d H:i'))->toBe('2026-12-15 06:00')
        ->and(BusinessDay::startOf(new CarbonImmutable('2026-12-16 06:00'))->format('Y-m-d H:i'))->toBe('2026-12-16 06:00');
});
