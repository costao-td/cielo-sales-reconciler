<?php

namespace App\Cielo;

use App\Models\Import;

/**
 * Resumo mostrado depois de uma importação (R-24).
 */
final readonly class ImportResult
{
    /**
     * @param  list<array{date: string, added: int, preserved_done: int, preserved_pending: int}>  $dates
     *                                                                                                     contagens por data de venda, em ordem crescente
     * @param  list<array{tid: string, field: string, stored: string|null, incoming: string|null}>  $divergences
     */
    public function __construct(
        public Import $import,
        public ?string $activeDate,
        public ?string $archivedPreviousDate,
        public array $dates,
        public array $divergences,
    ) {}

    /**
     * Datas da planilha que não são a data de "Hoje": foram para o Histórico (R-12).
     *
     * @return list<array{date: string, added: int, preserved_done: int, preserved_pending: int}>
     */
    public function routedToHistory(): array
    {
        return array_values(array_filter(
            $this->dates,
            fn (array $stats) => $stats['date'] !== $this->activeDate,
        ));
    }
}
