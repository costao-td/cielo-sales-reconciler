<?php

use App\Cielo\CellValue;

// Casos de test_cielo_date_parsing (5588ba1:tests/test_app.py#L45).
it('R-07 lê a data da venda em texto ou serial do Excel', function (mixed $input, ?string $expected) {
    expect(CellValue::date($input))->toBe($expected);
})->with([
    'DD/MM/AAAA' => ['14/12/2026', '2026-12-14'],
    'ISO' => ['2026-12-15', '2026-12-15'],
    'serial do Excel' => [46371, '2026-12-15'],
    'serial com hora' => [46371.75, '2026-12-15'],
    'vazio' => ['', null],
    'texto inválido' => ['invalid', null],
    'data inexistente' => ['31/02/2026', null],
    'serial fora da faixa' => [12, null],
]);

it('R-07 lê a hora da venda em texto ou fração do dia', function (mixed $input, ?string $expected) {
    expect(CellValue::time($input))->toBe($expected);
})->with([
    'HH:MM' => ['09:10', '09:10'],
    'HH:MM:SS' => ['18:05:42', '18:05'],
    'fração' => [0.5, '12:00'],
    'data e hora' => [46371.75, '18:00'],
    'vazio' => ['', null],
    'hora inválida' => ['25:00', null],
]);

it('lê parcelas; vazio é venda à vista', function (mixed $input, ?int $expected) {
    expect(CellValue::integer($input))->toBe($expected);
})->with([
    'número' => [10, 10],
    'texto' => ['6', 6],
    'vazio' => ['', null],
    'nulo' => [null, null],
    'traço' => ['-', null],
]);
