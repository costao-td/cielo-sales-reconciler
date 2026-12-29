<?php

use App\Cielo\BrazilianMoney;

// Casos de test_br_currency_with_thousands (5588ba1:tests/test_app.py#L35).
it('R-08 lê valores em formato brasileiro e americano', function (mixed $input, string $expected) {
    expect(BrazilianMoney::parse($input))->toBe($expected);
})->with([
    'milhar BR' => ['1.234,56', '1234.56'],
    'com R$' => ['R$ 12.345,67', '12345.67'],
    'milhões BR' => ['1.234.567,89', '1234567.89'],
    'sem milhar' => ['420,00', '420.00'],
    'formato US' => ['R$ 15,188.37', '15188.37'],
    'só milhar com ponto' => ['1.234', '1234.00'],
    'número nativo' => [1850.5, '1850.50'],
    'inteiro nativo' => [3450, '3450.00'],
    'float que não é exato em binário' => [890.4, '890.40'],
    'vazio' => ['', '0.00'],
    'nulo' => [null, '0.00'],
    'texto sem número' => ['abc', '0.00'],
    'espaço não separável' => ["R$\u{00a0}1.000,00", '1000.00'],
]);
