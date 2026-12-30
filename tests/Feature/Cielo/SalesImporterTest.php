<?php

use App\Cielo\CieloSpreadsheetParser;
use App\Cielo\ParsedSale;
use App\Cielo\SaleBatch;
use App\Cielo\SalesImporter;
use App\Enums\ImportSource;
use App\Enums\Shift;
use App\Models\Sale;
use App\Models\SaleDivergence;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Venda de teste; só o que importa para cada caso precisa ser informado. */
function fakeSale(string $tid, string $date = '2026-12-15', string $amount = '100.00'): ParsedSale
{
    return new ParsedSale($tid, $date, '10:00', 'Crédito à vista', null, 'Visa', $amount);
}

function fakeSheet(ParsedSale ...$sales): SaleBatch
{
    return new SaleBatch(array_values($sales), ignoredCount: 0, invalidCount: 0);
}

function markReconciled(string $tid, User $by, Shift $shift): void
{
    Sale::query()->where('tid', $tid)->update([
        'reconciled_at' => now(), 'reconciled_by_id' => $by->id,
        'reconciled_by_name' => $by->name, 'reconciled_shift' => $shift,
    ]);
}

beforeEach(function () {
    $this->importer = new SalesImporter;
    $this->ana = User::factory()->create(['name' => 'Ana Souza']);
    $this->bruno = User::factory()->create(['name' => 'Bruno Lima']);
});

it('R-21 R-24 grava vendas novas como pendentes e registra o resumo', function () {
    $parsed = (new CieloSpreadsheetParser)->parse(cieloFixture('demo_turno_14h.xlsx'));

    $result = $this->importer->import($parsed, $this->ana, Shift::Faturamento, 'demo_turno_14h.xlsx');

    expect(Sale::query()->count())->toBe(6)
        ->and(Sale::query()->pending()->count())->toBe(6)
        ->and($result->activeDate)->toBe('2026-12-14')
        ->and($result->import->only(['user_name', 'filename', 'added', 'ignored_count', 'preserved_done']))
        ->toBe(['user_name' => 'Ana Souza', 'filename' => 'demo_turno_14h.xlsx', 'added' => 6, 'ignored_count' => 2, 'preserved_done' => 0])
        ->and($result->import->shift)->toBe(Shift::Faturamento)
        ->and(Sale::query()->firstWhere('tid', 'DEMO0000000000001001')->gross_amount)->toBe('1850.00');
});

it('R-20 a passagem de turno mantém o que já foi lançado e só acrescenta o novo', function () {
    $parser = new CieloSpreadsheetParser;
    $this->importer->import($parser->parse(cieloFixture('demo_turno_14h.xlsx')), $this->ana, Shift::Faturamento, '14h.xlsx');
    markReconciled('DEMO0000000000001001', $this->ana, Shift::Faturamento);
    $before = Sale::query()->firstWhere('tid', 'DEMO0000000000001001');

    $result = $this->importer->import($parser->parse(cieloFixture('demo_turno_18h.xlsx')), $this->bruno, Shift::Recepcao, '18h.xlsx');

    // 18h tem as 6 vendas de 14h + 3 novas (TIDs ...1007 a ...1009); res/PAY ficam de fora.
    expect($result->import->added)->toBe(3)
        ->and($result->import->preserved_done)->toBe(1)
        ->and($result->import->preserved_pending)->toBe(5)
        ->and($result->import->ignored_count)->toBe(3);

    $after = Sale::query()->firstWhere('tid', 'DEMO0000000000001001');
    expect($after->reconciled_by_name)->toBe('Ana Souza')
        ->and($after->reconciled_shift)->toBe(Shift::Faturamento)
        ->and($after->reconciled_at->equalTo($before->reconciled_at))->toBeTrue()
        ->and(Sale::query()->firstWhere('tid', 'DEMO0000000000001007')->isReconciled())->toBeFalse();
});

it('R-20a não sobrescreve valor diferente e registra a divergência uma única vez', function () {
    $this->importer->import(fakeSheet(fakeSale('TID-001', amount: '1850.00')), $this->ana, Shift::Faturamento, 'a.xlsx');
    markReconciled('TID-001', $this->ana, Shift::Faturamento);

    $result = $this->importer->import(fakeSheet(fakeSale('TID-001', amount: '9999.99')), $this->bruno, Shift::Recepcao, 'b.xlsx');
    $this->importer->import(fakeSheet(fakeSale('TID-001', amount: '9999.99')), $this->bruno, Shift::Recepcao, 'c.xlsx');

    expect(Sale::query()->firstWhere('tid', 'TID-001')->gross_amount)->toBe('1850.00')
        ->and($result->import->divergent_count)->toBe(1)
        ->and($result->divergences)->toBe([
            ['tid' => 'TID-001', 'field' => 'gross_amount', 'stored' => '1850.00', 'incoming' => '9999.99'],
        ])
        ->and(SaleDivergence::query()->count())->toBe(1);
});

it('R-20a o banco não deixa apagar uma venda que tem divergência registrada', function () {
    $this->importer->import(fakeSheet(fakeSale('TID-001', amount: '1850.00')), $this->ana, Shift::Faturamento, 'a.xlsx');
    $this->importer->import(fakeSheet(fakeSale('TID-001', amount: '9999.99')), $this->bruno, Shift::Recepcao, 'b.xlsx');
    $sale = Sale::query()->firstWhere('tid', 'TID-001');

    // DB::transaction cria um ponto de retorno: o erro do banco não derruba a transação do teste.
    expect(fn () => DB::transaction(fn () => $sale->delete()))->toThrow(QueryException::class);
    expect(SaleDivergence::query()->where('sale_id', $sale->id)->count())->toBe(1);
});

it('R-20a sem diferença não gera divergência', function () {
    $this->importer->import(fakeSheet(fakeSale('TID-001')), $this->ana, Shift::Faturamento, 'a.xlsx');

    $result = $this->importer->import(fakeSheet(fakeSale('TID-001')), $this->ana, Shift::Faturamento, 'a.xlsx');

    expect($result->divergences)->toBe([])
        ->and($result->import->divergent_count)->toBe(0);
});

it('R-22 TID repetido no mesmo arquivo vale só a primeira linha', function () {
    $result = $this->importer->import(
        fakeSheet(fakeSale('TID-001', amount: '10.00'), fakeSale('TID-001', amount: '20.00'), fakeSale('TID-002')),
        $this->ana, Shift::Faturamento, 'dup.xlsx',
    );

    expect($result->import->added)->toBe(2)
        ->and($result->import->duplicates_in_file)->toBe(1)
        ->and(Sale::query()->firstWhere('tid', 'TID-001')->gross_amount)->toBe('10.00');
});

it('R-11 R-12 com várias datas, "Hoje" é a mais nova e as outras vão para o Histórico', function () {
    $result = $this->importer->import(
        fakeSheet(fakeSale('TID-OLD', '2026-12-14'), fakeSale('TID-001', '2026-12-15'), fakeSale('TID-002', '2026-12-15')),
        $this->ana, Shift::Faturamento, 'misto.xlsx',
    );

    expect($result->activeDate)->toBe('2026-12-15')
        ->and($result->archivedPreviousDate)->toBeNull()
        ->and($result->routedToHistory())->toBe([
            ['date' => '2026-12-14', 'added' => 1, 'preserved_done' => 0, 'preserved_pending' => 0],
        ]);
});

it('R-13 planilha só com data mais antiga não muda "Hoje"', function () {
    $this->importer->import(fakeSheet(fakeSale('TID-16', '2026-12-16')), $this->ana, Shift::Faturamento, '16.xlsx');

    $result = $this->importer->import(fakeSheet(fakeSale('TID-15-EXTRA', '2026-12-15')), $this->ana, Shift::Faturamento, '15.xlsx');

    expect($result->activeDate)->toBe('2026-12-16')
        ->and($result->archivedPreviousDate)->toBeNull()
        ->and($result->routedToHistory()[0]['date'])->toBe('2026-12-15');
});

it('R-14 data mais nova passa a ser "Hoje" e o resumo informa a anterior', function () {
    $this->importer->import(fakeSheet(fakeSale('TID-16', '2026-12-16')), $this->ana, Shift::Faturamento, '16.xlsx');

    $result = $this->importer->import(fakeSheet(fakeSale('TID-17', '2026-12-17')), $this->ana, Shift::Faturamento, '17.xlsx');

    expect($result->activeDate)->toBe('2026-12-17')
        ->and($result->archivedPreviousDate)->toBe('2026-12-16')
        ->and(Sale::activeDate())->toBe('2026-12-17');
});

it('R-23 venda já lançada continua lançada quando reaparece em planilha de outro dia', function () {
    $this->importer->import(fakeSheet(fakeSale('TID-001', '2026-12-15')), $this->ana, Shift::Faturamento, '15.xlsx');
    markReconciled('TID-001', $this->ana, Shift::Faturamento);

    $result = $this->importer->import(
        fakeSheet(fakeSale('TID-001', '2026-12-15'), fakeSale('TID-NEW-16', '2026-12-16')),
        $this->ana, Shift::Faturamento, '16.xlsx',
    );

    expect($result->activeDate)->toBe('2026-12-16')
        ->and($result->routedToHistory())->toBe([
            ['date' => '2026-12-15', 'added' => 0, 'preserved_done' => 1, 'preserved_pending' => 0],
        ])
        ->and(Sale::query()->firstWhere('tid', 'TID-001')->isReconciled())->toBeTrue();
});

it('integração: lote sem pessoa logada fica registrado como origem api, sem turno', function () {
    $result = $this->importer->import(
        fakeSheet(fakeSale('TID-API-1')),
        null,
        null,
        'API Cielo 15/12',
        ImportSource::Api,
    );

    expect($result->import->source)->toBe(ImportSource::Api)
        ->and($result->import->user_id)->toBeNull()
        ->and($result->import->user_name)->toBe(SalesImporter::SYSTEM_NAME)
        ->and($result->import->shift)->toBeNull()
        ->and(Sale::query()->firstWhere('tid', 'TID-API-1')->isReconciled())->toBeFalse();
});

it('planilha enviada na tela fica registrada como origem planilha', function () {
    $result = $this->importer->import(fakeSheet(fakeSale('TID-1')), $this->ana, Shift::Faturamento, 'a.xlsx');

    expect($result->import->refresh()->source)->toBe(ImportSource::Planilha);
});
