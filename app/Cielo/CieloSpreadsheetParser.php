<?php

namespace App\Cielo;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Lê a planilha "Detalhado de vendas" exportada pela Cielo (.xlsx ou .xls).
 *
 * Portado de parseCieloWorkbook (5588ba1:js/excel.js#L65). Requisitos R-01 a R-09a.
 */
final class CieloSpreadsheetParser
{
    private const HEADER_MARKER = 'NUMERO DO PEDIDO';

    /** Coluna => nomes aceitos no cabeçalho (já normalizados). R-03. */
    private const COLUMNS = [
        'sale_date' => ['DATA DA VENDA'],
        'sale_time' => ['HORA DA VENDA', 'HORA'],
        'payment_method' => ['FORMA DE PAGAMENTO'],
        'installments' => ['QUANTIDADE TOTAL DE PARCELAS', 'PARCELAS'],
        'card_brand' => ['BANDEIRA'],
        'gross_amount' => ['VALOR BRUTO'],
        'tid' => ['TID'],
    ];

    private const REQUIRED = [
        'sale_date' => 'Data da venda',
        'gross_amount' => 'Valor bruto',
    ];

    /** Pedidos gerados por integrações automáticas; não são lançados à mão. R-05. */
    private const IGNORED_ORDER_PREFIXES = ['res', 'PAY'];

    public function parse(string $path): SaleBatch
    {
        $rows = $this->readFirstSheet($path);

        $headerIndex = $this->findHeaderRow($rows);
        $header = array_map(self::normalizeHeader(...), $rows[$headerIndex]);
        $columns = $this->mapColumns($header);
        $orderColumn = array_search(self::HEADER_MARKER, $header, true);

        // Data do calendário, não o dia operacional: a venda das 00:30 já é de hoje.
        $today = CarbonImmutable::now()->format('Y-m-d');

        $sales = [];
        $ignored = 0;
        $invalid = 0;
        $fallbackCounter = [];

        foreach (array_slice($rows, $headerIndex + 1, preserve_keys: true) as $index => $row) {
            if (! self::hasAnyValue($row)) {
                continue; // R-04
            }

            $order = trim((string) ($row[$orderColumn] ?? ''));
            if (self::isIgnoredOrder($order)) {
                $ignored++;

                continue;
            }

            $saleDate = CellValue::date($this->cell($row, $columns, 'sale_date'));
            if ($saleDate === null || $saleDate > $today) {
                $invalid++; // R-09a: ex. linha de totais, ou data futura que viraria a "Última data"

                continue;
            }

            $fields = [
                'saleDate' => $saleDate,
                'saleTime' => CellValue::time($this->cell($row, $columns, 'sale_time')),
                'paymentMethod' => CellValue::text($this->cell($row, $columns, 'payment_method')),
                'installments' => CellValue::integer($this->cell($row, $columns, 'installments')),
                'cardBrand' => CellValue::text($this->cell($row, $columns, 'card_brand')),
                'grossAmount' => BrazilianMoney::parse($this->cell($row, $columns, 'gross_amount')),
            ];

            $tid = CellValue::text($this->cell($row, $columns, 'tid'))
                ?? self::fallbackTid($fields, $fallbackCounter);

            $sale = new ParsedSale($tid, ...$fields);
            self::assertFitsColumns($sale, $index + 1); // o índice começa em 0; a planilha, na linha 1
            $sales[] = $sale;
        }

        return new SaleBatch($sales, $ignored, $invalid);
    }

    /**
     * Valor que não cabe na coluna de sales (ver a migration create_sales_table) faria o
     * PostgreSQL recusar a gravação, e a pessoa veria um erro 500. Aqui vira uma mensagem.
     */
    private static function assertFitsColumns(ParsedSale $sale, int $line): void
    {
        foreach ([
            ['TID', $sale->tid, 64],
            ['Forma de pagamento', $sale->paymentMethod, 100],
            ['Bandeira', $sale->cardBrand, 50],
        ] as [$label, $value, $max]) {
            if (mb_strlen($value ?? '') > $max) {
                throw new InvalidSpreadsheetException("Linha {$line}: {$label} com mais de {$max} caracteres.");
            }
        }

        if (abs($sale->installments ?? 0) > 32767) { // smallint
            throw new InvalidSpreadsheetException("Linha {$line}: Quantidade total de parcelas acima do limite.");
        }

        if (BigDecimal::of($sale->grossAmount)->abs()->isGreaterThan('9999999999.99')) { // numeric(12,2)
            throw new InvalidSpreadsheetException("Linha {$line}: Valor bruto acima do limite.");
        }
    }

    /** @return array<int, array<int, mixed>> */
    private function readFirstSheet(string $path): array
    {
        try {
            // Só aceita os leitores de Excel (R-01), mesmo que o arquivo finja ser outro tipo.
            $reader = IOFactory::createReaderForFile($path, [IOFactory::READER_XLSX, IOFactory::READER_XLS]);
            $reader->setReadDataOnly(true);
            $sheet = $reader->load($path)->getSheet(0);
        } catch (SpreadsheetException) {
            throw new InvalidSpreadsheetException('Não foi possível ler o arquivo. Envie uma planilha .xlsx ou .xls exportada da Cielo.');
        }

        // calculateFormulas: false — não executa fórmulas do arquivo (ex.: WEBSERVICE faria
        // o servidor acessar URLs escolhidas por quem montou a planilha).
        return $sheet->toArray(null, false, false, false);
    }

    /**
     * Linha cujo cabeçalho contém "Número do pedido". Se houver mais de uma, prefere a
     * que também tem TID ou Valor bruto (evita a linha de filtros no topo). R-02.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function findHeaderRow(array $rows): int
    {
        $found = null;
        foreach ($rows as $i => $row) {
            $cells = array_map(self::normalizeHeader(...), $row);
            if (! in_array(self::HEADER_MARKER, $cells, true)) {
                continue;
            }
            $found = $i;
            if (in_array('TID', $cells, true) || in_array('VALOR BRUTO', $cells, true)) {
                break;
            }
        }

        if ($found === null) {
            throw new InvalidSpreadsheetException("Cabeçalho 'Número do pedido' não encontrado na planilha.");
        }

        return $found;
    }

    /**
     * @param  array<int, string>  $header
     * @return array<string, int>
     */
    private function mapColumns(array $header): array
    {
        $map = [];
        foreach (self::COLUMNS as $column => $aliases) {
            foreach ($aliases as $alias) {
                $index = array_search($alias, $header, true);
                if ($index !== false) {
                    $map[$column] = $index;
                    break;
                }
            }
        }

        $missing = array_values(array_diff_key(self::REQUIRED, $map));
        if ($missing !== []) {
            throw new InvalidSpreadsheetException('Coluna obrigatória não encontrada: '.implode(', ', $missing).'.');
        }

        return $map;
    }

    /**
     * @param  array<int, mixed>  $row
     * @param  array<string, int>  $columns
     */
    private function cell(array $row, array $columns, string $column): mixed
    {
        return isset($columns[$column]) ? ($row[$columns[$column]] ?? null) : null;
    }

    /**
     * TID estável para linhas sem TID: mesmo conteúdo gera o mesmo código em toda
     * importação; linhas idênticas no mesmo arquivo recebem _1, _2... R-06.
     *
     * @param  array<string, string|int|null>  $fields
     * @param  array<string, int>  $counter
     */
    private static function fallbackTid(array $fields, array &$counter): string
    {
        $hash = hash('fnv1a32', implode('|', array_map(strval(...), $fields)));
        $counter[$hash] = ($counter[$hash] ?? 0) + 1;

        return "SEM_TID_{$hash}_{$counter[$hash]}";
    }

    private static function isIgnoredOrder(string $order): bool
    {
        foreach (self::IGNORED_ORDER_PREFIXES as $prefix) {
            if (str_starts_with($order, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<int, mixed>  $row */
    private static function hasAnyValue(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return true;
            }
        }

        return false;
    }

    /** "Número  do pedido" → "NUMERO DO PEDIDO" (sem acento, maiúsculo, espaços únicos). */
    public static function normalizeHeader(mixed $value): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
        $s = \Normalizer::normalize($s, \Normalizer::FORM_D) ?: $s;

        return mb_strtoupper(preg_replace('/\p{Mn}/u', '', $s) ?? $s);
    }
}
