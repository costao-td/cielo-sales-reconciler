<?php

namespace App\Cielo;

use App\Models\Sale;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Planilha .xlsx de uma data, com status da conferência e linhas de total (R-57).
 * Portado de exportBatchToExcel (5588ba1:js/excel.js#L196).
 */
final class SalesExport
{
    private const HEADERS = [
        'Data da venda', 'Hora da venda', 'Forma de pagamento', 'Quantidade total de parcelas',
        'Bandeira', 'Valor bruto', 'TID', 'Status', 'Turno', 'Lançado por', 'Lançado em',
    ];

    private const AMOUNT_COLUMN = 'F';

    /** @param Collection<int, Sale> $sales */
    public static function build(Collection $sales): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        // Texto da planilha importada ou do nome da pessoa entra como texto: um valor que
        // começa com "=" não vira fórmula no Excel de quem abre o arquivo. O false mantém
        // número como número, para o valor bruto continuar somável.
        $spreadsheet->setValueBinder((new StringValueBinder)->setNumericConversion(false));
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Vendas');
        $sheet->fromArray(self::HEADERS);

        $row = 2;
        foreach ($sales as $sale) {
            $done = $sale->isReconciled();
            $sheet->fromArray([
                $sale->sale_date->format('d/m/Y'),
                $sale->sale_time === null ? '' : substr($sale->sale_time, 0, 5),
                $sale->payment_method ?? '',
                $sale->installments ?? '',
                $sale->card_brand ?? '',
                (float) $sale->gross_amount, // número no Excel, para somar; o valor exato está no banco
                $sale->tid,
                $done ? 'Lançado' : 'Pendente',
                $done ? $sale->reconciled_shift?->value : '',
                $done ? $sale->reconciled_by_name : '',
                $done ? $sale->reconciled_at?->format('d/m/Y H:i') : '',
            ], null, "A{$row}", true);
            $row++;
        }

        $done = $sales->filter->isReconciled();
        $pending = $sales->reject->isReconciled();
        // Soma em decimal exato; só vira número do Excel no final.
        $sum = fn (Collection $items) => (float) SalesDay::money(
            $items->reduce(fn (BigDecimal $carry, Sale $s) => $carry->plus($s->gross_amount), BigDecimal::zero()),
        );

        $row++; // linha em branco antes dos totais, como no app antigo
        foreach ([
            ['TOTAL GERAL', $sum($sales)],
            ["TOTAL LANÇADO ({$done->count()})", $sum($done)],
            ["TOTAL PENDENTE ({$pending->count()})", $sum($pending)],
        ] as [$label, $value]) {
            $sheet->setCellValue("A{$row}", $label);
            $sheet->setCellValue(self::AMOUNT_COLUMN.$row, $value);
            $sheet->getStyle("A{$row}:".self::AMOUNT_COLUMN.$row)->getFont()->setBold(true);
            $row++;
        }

        $sheet->getStyle(self::AMOUNT_COLUMN.'2:'.self::AMOUNT_COLUMN.$row)
            ->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
        $sheet->getStyle('A1:K1')->getFont()->setBold(true);
        foreach (range('A', 'K') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        return $spreadsheet;
    }

    /** Ex.: Relatorio_Vendas_2026-12-15_1432.xlsx */
    public static function filename(string $date): string
    {
        return 'Relatorio_Vendas_'.$date.'_'.now()->format('Hi').'.xlsx';
    }
}
