<?php

namespace App\Cielo;

/**
 * Lote de vendas pronto para o SalesImporter, venha de onde vier.
 *
 * Hoje quem monta o lote é o leitor de planilha (CieloSpreadsheetParser). Uma futura
 * integração com a API da Cielo só precisa montar o mesmo lote; as regras de mesclagem
 * por TID continuam no SalesImporter.
 */
final readonly class SaleBatch
{
    /**
     * @param  list<ParsedSale>  $sales
     * @param  int  $ignoredCount  linhas de pedido "res"/"PAY" descartadas (R-05)
     * @param  int  $invalidCount  linhas sem "Data da venda" válida (R-09a)
     */
    public function __construct(
        public array $sales,
        public int $ignoredCount = 0,
        public int $invalidCount = 0,
    ) {}
}
