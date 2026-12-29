<?php

use App\Enums\Role;
use App\Models\Sale;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

it('R-57 exporta a data em .xlsx com status, quem lançou e totais', function () {
    $this->travelTo('2026-12-15 14:32:00');
    $ana = User::factory()->role(Role::Faturamento)->create(['name' => 'Ana Souza']);
    Sale::factory()->reconciledBy($ana)->create([
        'tid' => 'TID-1', 'sale_date' => '2026-12-15', 'sale_time' => '09:10', 'gross_amount' => '1850.00',
        'payment_method' => 'Crédito à vista', 'card_brand' => 'Visa',
    ]);
    Sale::factory()->create(['tid' => 'TID-2', 'sale_date' => '2026-12-15', 'gross_amount' => '0.10']);
    Sale::factory()->create(['tid' => 'OUTRA-DATA', 'sale_date' => '2026-12-14']);

    $response = $this->actingAs(User::factory()->create())->get(route('sales.export', '2026-12-15'));

    $response->assertOk()
        ->assertDownload('Relatorio_Vendas_2026-12-15_1432.xlsx');

    $path = sys_get_temp_dir().'/export_'.bin2hex(random_bytes(4)).'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $sheet = IOFactory::load($path)->getActiveSheet();
    $rows = $sheet->toArray(null, false, false, false);

    expect($rows[0])->toBe([
        'Data da venda', 'Hora da venda', 'Forma de pagamento', 'Quantidade total de parcelas',
        'Bandeira', 'Valor bruto', 'TID', 'Status', 'Turno', 'Lançado por', 'Lançado em',
    ])
        ->and(array_slice($rows[1], 0, 11))->toBe([
            '15/12/2026', '09:10', 'Crédito à vista', null, 'Visa', 1850.0, 'TID-1',
            'Lançado', 'Faturamento', 'Ana Souza', '15/12/2026 14:32',
        ])
        ->and($rows[2][6])->toBe('TID-2')
        ->and($rows[2][7])->toBe('Pendente')
        ->and(array_column($rows, 6))->not->toContain('OUTRA-DATA')
        ->and([$rows[4][0], $rows[4][5]])->toBe(['TOTAL GERAL', 1850.1])
        ->and([$rows[5][0], $rows[5][5]])->toBe(['TOTAL LANÇADO (1)', 1850.0])
        ->and([$rows[6][0], $rows[6][5]])->toBe(['TOTAL PENDENTE (1)', 0.1])
        ->and($sheet->getStyle('F2')->getNumberFormat()->getFormatCode())->toBe('#,##0.00');
});

it('R-57 data sem vendas não exporta', function () {
    $this->actingAs(User::factory()->create())->get(route('sales.export', '2026-12-01'))->assertNotFound();
});

it('R-57 texto que começa com "=" sai como texto, não como fórmula', function () {
    $ana = User::factory()->role(Role::Faturamento)->create(['name' => '=1+1']);
    Sale::factory()->reconciledBy($ana)->create([
        'tid' => '=1+2',
        'payment_method' => '=HYPERLINK("http://site-falso","Abrir")',
        'card_brand' => '=1+3',
    ]);

    $response = $this->actingAs($ana)->get(route('sales.export', '2026-12-15'));

    $path = sys_get_temp_dir().'/export_'.bin2hex(random_bytes(4)).'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $sheet = IOFactory::load($path)->getActiveSheet();

    foreach (['C2' => '=HYPERLINK("http://site-falso","Abrir")', 'E2' => '=1+3', 'G2' => '=1+2', 'J2' => '=1+1'] as $cell => $text) {
        expect($sheet->getCell($cell)->getDataType())->toBe(DataType::TYPE_STRING)
            ->and($sheet->getCell($cell)->getValue())->toBe($text);
    }
});
