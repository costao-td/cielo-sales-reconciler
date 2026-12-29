<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Caminho de uma planilha de exemplo em tests/Fixtures/cielo. */
function cieloFixture(string $name): string
{
    return __DIR__.'/Fixtures/cielo/'.$name;
}

/**
 * Cabeçalho no layout "Hoje" da Cielo, reduzido às colunas que o app usa.
 *
 * @return list<string>
 */
function cieloHeader(): array
{
    return ['Data da venda', 'Hora da venda', 'Forma de pagamento', 'Quantidade total de parcelas',
        'Bandeira', 'Valor bruto', 'Número do pedido', 'TID'];
}

/**
 * Monta uma planilha .xlsx temporária com as linhas dadas e devolve o caminho.
 * A primeira linha simula o título do relatório Cielo, antes do cabeçalho.
 *
 * @param  list<list<mixed>>  $rows  linhas de dados (sem o cabeçalho)
 * @param  list<string>|null  $header
 */
function makeCieloSheet(array $rows, ?array $header = null): string
{
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray(
        [['Detalhado de vendas Cielo'], [], $header ?? cieloHeader(), ...$rows],
        null,
        'A1',
        true,
    );

    $path = sys_get_temp_dir().'/cielo_'.bin2hex(random_bytes(6)).'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}
