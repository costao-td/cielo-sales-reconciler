<?php

use App\Cielo\CieloSpreadsheetParser;
use App\Cielo\InvalidSpreadsheetException;
use App\Cielo\ParsedSale;

beforeEach(function () {
    $this->parser = new CieloSpreadsheetParser;
});

it('R-02 R-03 R-05 lê o layout "Hoje" da Cielo e descarta pedidos res/PAY', function () {
    $sheet = $this->parser->parse(cieloFixture('demo_dia_15dez.xlsx'));

    expect($sheet->ignoredCount)->toBe(2)
        ->and($sheet->invalidCount)->toBe(0)
        ->and($sheet->sales)->toHaveCount(6)
        ->and(array_map(fn (ParsedSale $s) => $s->tid, $sheet->sales))
        ->not->toContain('DEMO15DEZ00000009901', 'DEMO15DEZ00000009902');

    expect($sheet->sales[0])->toEqual(new ParsedSale(
        tid: 'DEMO15DEZ00000000001',
        saleDate: '2026-12-15',
        saleTime: '08:45',
        paymentMethod: 'Crédito parcelado loja',
        installments: 10,
        cardBrand: 'Mastercard',
        grossAmount: '3450.00',
    ));

    // Valor em texto BR e venda à vista sem parcelas.
    expect($sheet->sales[1]->grossAmount)->toBe('4890.00')
        ->and($sheet->sales[2]->grossAmount)->toBe('890.40')
        ->and($sheet->sales[2]->installments)->toBeNull();
});

it('R-03 lê o layout "Histórico" (46 colunas) da Cielo', function () {
    $sheet = $this->parser->parse(cieloFixture('demo_dia_16dez.xlsx'));

    expect($sheet->ignoredCount)->toBe(2)
        ->and($sheet->sales)->toHaveCount(5)
        ->and($sheet->sales[1]->grossAmount)->toBe('3190.25');
});

it('R-03 aceita os apelidos "Hora" e "Parcelas" e o cabeçalho "Valor Bruto"', function () {
    $sheet = $this->parser->parse(cieloFixture('demo_turno_14h.xlsx'));

    expect($sheet->ignoredCount)->toBe(2)
        ->and($sheet->sales)->toHaveCount(6)
        ->and($sheet->sales[0]->saleTime)->toBe('09:14')
        ->and($sheet->sales[1]->installments)->toBe(3)
        ->and($sheet->sales[0]->grossAmount)->toBe('1850.00');
});

it('R-02 recusa planilha sem o cabeçalho "Número do pedido"', function () {
    $path = makeCieloSheet([['15/12/2026', 100]], ['Data da venda', 'Valor bruto']);

    $this->parser->parse($path);
})->throws(InvalidSpreadsheetException::class, "Cabeçalho 'Número do pedido' não encontrado");

it('R-09a recusa planilha sem as colunas obrigatórias', function () {
    $path = makeCieloSheet([['95001', 'TID-1']], ['Número do pedido', 'TID']);

    $this->parser->parse($path);
})->throws(InvalidSpreadsheetException::class, 'Data da venda, Valor bruto');

it('R-01 recusa arquivo que não é planilha', function () {
    $path = sys_get_temp_dir().'/cielo_fake_'.bin2hex(random_bytes(4)).'.xlsx';
    file_put_contents($path, 'isto não é uma planilha');

    $this->parser->parse($path);
})->throws(InvalidSpreadsheetException::class);

it('R-04 R-09a ignora linhas vazias e conta linhas sem data válida', function () {
    $path = makeCieloSheet([
        ['15/12/2026', '09:10', 'Crédito à vista', null, 'Visa', '100,00', '1', 'TID-1'],
        [null, null, null, null, null, null, null, null],
        ['TOTAL', null, null, null, null, '100,00', null, null],
    ]);

    $sheet = $this->parser->parse($path);

    expect($sheet->sales)->toHaveCount(1)
        ->and($sheet->invalidCount)->toBe(1);
});

it('R-05 o filtro res/PAY diferencia maiúsculas, como no app antigo', function () {
    $path = makeCieloSheet([
        ['15/12/2026', '09:10', 'Crédito', 1, 'Visa', 100, 'res-1', 'TID-1'],
        ['15/12/2026', '09:11', 'Crédito', 1, 'Visa', 100, 'PAY-2', 'TID-2'],
        ['15/12/2026', '09:12', 'Crédito', 1, 'Visa', 100, 'RES-3', 'TID-3'],
        ['15/12/2026', '09:13', 'Crédito', 1, 'Visa', 100, 'pay-4', 'TID-4'],
    ]);

    $sheet = $this->parser->parse($path);

    expect($sheet->ignoredCount)->toBe(2)
        ->and(array_map(fn (ParsedSale $s) => $s->tid, $sheet->sales))->toBe(['TID-3', 'TID-4']);
});

it('R-06 cria TID estável para linhas sem TID', function () {
    $row = ['15/12/2026', '09:10', 'Crédito', 1, 'Visa', '100,00', '95001', null];
    $path = makeCieloSheet([$row, $row]);

    $first = $this->parser->parse($path);
    $again = $this->parser->parse($path);

    expect($first->sales[0]->tid)->toStartWith('SEM_TID_')->toEndWith('_1')
        ->and($first->sales[1]->tid)->toEndWith('_2')
        ->and($again->sales[0]->tid)->toBe($first->sales[0]->tid);
});

it('R-07 lê data serial e hora fracionária do Excel', function () {
    $path = makeCieloSheet([[46371, 0.5, 'Crédito', 2, 'Elo', 250.5, '95001', 'TID-SERIAL']]);

    $sale = $this->parser->parse($path)->sales[0];

    expect($sale->saleDate)->toBe('2026-12-15')
        ->and($sale->saleTime)->toBe('12:00')
        ->and($sale->grossAmount)->toBe('250.50');
});

it('R-09a recusa valor que não cabe na coluna do banco e aponta a linha', function (int $column, mixed $value, string $message) {
    $row = ['15/12/2026', '09:10', 'Crédito', 1, 'Visa', '100,00', '1', 'TID-1'];
    $row[$column] = $value;

    expect(fn () => $this->parser->parse(makeCieloSheet([$row])))
        ->toThrow(InvalidSpreadsheetException::class, $message);
})->with([
    'TID' => [7, str_repeat('A', 65), 'Linha 4: TID com mais de 64 caracteres.'],
    'forma de pagamento' => [2, str_repeat('A', 101), 'Linha 4: Forma de pagamento com mais de 100 caracteres.'],
    'bandeira' => [4, str_repeat('A', 51), 'Linha 4: Bandeira com mais de 50 caracteres.'],
    'parcelas' => [3, 40000, 'Linha 4: Quantidade total de parcelas acima do limite.'],
    'valor bruto' => [5, '12.345.678.901,00', 'Linha 4: Valor bruto acima do limite.'],
]);

it('R-09a aceita valores no limite das colunas', function () {
    $path = makeCieloSheet([[
        '15/12/2026', '09:10', str_repeat('A', 100), 32767, str_repeat('B', 50), '9.999.999.999,99', '1', str_repeat('C', 64),
    ]]);

    expect($this->parser->parse($path)->sales)->toHaveCount(1);
});
