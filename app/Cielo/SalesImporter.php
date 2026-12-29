<?php

namespace App\Cielo;

use App\Enums\ImportSource;
use App\Enums\Shift;
use App\Models\Import;
use App\Models\Sale;
use App\Models\SaleDivergence;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Grava um lote de vendas (planilha ou integração) mesclando pelo TID.
 *
 * Regras (portadas de 5588ba1:backend/storage.py#L756):
 * - TID novo entra como pendente (R-21).
 * - TID já gravado nunca é alterado: status, quem lançou e valores ficam (R-20).
 *   Se algum campo da Cielo vier diferente, registra uma divergência (R-20a).
 * - TID repetido no mesmo arquivo: vale a primeira linha (R-22).
 */
final class SalesImporter
{
    private const LOCK_NAME = 'sales-import';

    private const CHUNK = 500;

    /** Nome gravado como "quem importou" quando não há pessoa (integração automática). */
    public const SYSTEM_NAME = 'Sistema';

    /**
     * @param  User|null  $user  null quando o lote vem de uma integração, sem pessoa logada
     * @param  string  $filename  nome do arquivo, ou uma descrição do lote na integração
     */
    public function import(
        SaleBatch $sheet,
        ?User $user,
        ?Shift $shift,
        string $filename,
        ImportSource $source = ImportSource::Planilha,
    ): ImportResult {
        // Duas estações importando ao mesmo tempo poderiam inserir o mesmo TID novo;
        // a trava faz uma esperar a outra terminar (até 15 s).
        return Cache::lock(self::LOCK_NAME, 60)->block(15, fn () => DB::transaction(
            fn () => $this->run($sheet, $user, $shift, $filename, $source),
        ));
    }

    private function run(SaleBatch $sheet, ?User $user, ?Shift $shift, string $filename, ImportSource $source): ImportResult
    {
        $previousActiveDate = Sale::activeDate();

        [$unique, $duplicates] = $this->deduplicate($sheet->sales);

        $import = Import::create([
            'source' => $source,
            'user_id' => $user?->id,
            'user_name' => $user->name ?? self::SYSTEM_NAME,
            'shift' => $shift,
            'filename' => mb_substr($filename, 0, 200),
            'duplicates_in_file' => $duplicates,
            'ignored_count' => $sheet->ignoredCount,
            'invalid_count' => $sheet->invalidCount,
        ]);

        $existing = $this->existingSales(array_keys($unique));

        $dates = [];
        $newRows = [];
        $divergences = [];
        $now = now();

        foreach ($unique as $tid => $parsed) {
            $stored = $existing->get($tid);
            // A venda já gravada vale pela data do banco, mesmo que a planilha traga outra.
            $date = $stored?->sale_date->format('Y-m-d') ?? $parsed->saleDate;
            $dates[$date] ??= ['date' => $date, 'added' => 0, 'preserved_done' => 0, 'preserved_pending' => 0];

            if ($stored === null) {
                $newRows[] = $this->newRow($parsed, $import, $now);
                $dates[$date]['added']++;

                continue;
            }

            $dates[$date][$stored->isReconciled() ? 'preserved_done' : 'preserved_pending']++;

            foreach ($this->diff($stored, $parsed) as $field => [$storedValue, $incomingValue]) {
                $divergences[] = [
                    'sale' => $stored, 'field' => $field, 'stored' => $storedValue, 'incoming' => $incomingValue,
                ];
            }
        }

        foreach (array_chunk($newRows, self::CHUNK) as $chunk) {
            Sale::query()->insert($chunk);
        }

        $this->recordDivergences($divergences, $import);

        ksort($dates);
        $import->update([
            'added' => array_sum(array_column($dates, 'added')),
            'preserved_done' => array_sum(array_column($dates, 'preserved_done')),
            'preserved_pending' => array_sum(array_column($dates, 'preserved_pending')),
            'divergent_count' => count(array_unique(array_map(fn ($d) => $d['sale']->id, $divergences))),
        ]);

        $activeDate = Sale::activeDate();

        return new ImportResult(
            import: $import,
            activeDate: $activeDate,
            archivedPreviousDate: $previousActiveDate !== null && $activeDate > $previousActiveDate
                ? $previousActiveDate
                : null,
            dates: array_values($dates),
            divergences: array_map(fn (array $d) => [
                'tid' => $d['sale']->tid, 'field' => $d['field'], 'stored' => $d['stored'], 'incoming' => $d['incoming'],
            ], $divergences),
        );
    }

    /**
     * @param  list<ParsedSale>  $sales
     * @return array{0: array<string, ParsedSale>, 1: int}
     */
    private function deduplicate(array $sales): array
    {
        $unique = [];
        $duplicates = 0;
        foreach ($sales as $sale) {
            if (isset($unique[$sale->tid])) {
                $duplicates++;

                continue;
            }
            $unique[$sale->tid] = $sale;
        }

        return [$unique, $duplicates];
    }

    /**
     * @param  list<string>  $tids
     * @return Collection<string, Sale>
     */
    private function existingSales(array $tids): Collection
    {
        return collect(array_chunk($tids, self::CHUNK))
            ->flatMap(fn (array $chunk) => Sale::query()->whereIn('tid', $chunk)->get())
            ->keyBy('tid');
    }

    /** @return array<string, mixed> */
    private function newRow(ParsedSale $sale, Import $import, \DateTimeInterface $now): array
    {
        return [
            'tid' => $sale->tid,
            'sale_date' => $sale->saleDate,
            'sale_time' => $sale->saleTime,
            'payment_method' => $sale->paymentMethod,
            'installments' => $sale->installments,
            'card_brand' => $sale->cardBrand,
            'gross_amount' => $sale->grossAmount,
            'import_id' => $import->id,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * Campos da Cielo que mudaram entre o que está gravado e o que chegou.
     *
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    private function diff(Sale $stored, ParsedSale $incoming): array
    {
        $storedFields = [
            'sale_date' => $stored->sale_date->format('Y-m-d'),
            'sale_time' => $stored->sale_time === null ? null : substr($stored->sale_time, 0, 5),
            'payment_method' => $stored->payment_method,
            'installments' => $stored->installments === null ? null : (string) $stored->installments,
            'card_brand' => $stored->card_brand,
            'gross_amount' => $stored->gross_amount,
        ];

        $changes = [];
        foreach ($incoming->cieloFields() as $field => $value) {
            if ($storedFields[$field] !== $value) {
                $changes[$field] = [$storedFields[$field], $value];
            }
        }

        return $changes;
    }

    /**
     * Grava cada divergência uma vez só: reimportar a mesma planilha não duplica o aviso.
     *
     * @param  list<array{sale: Sale, field: string, stored: string|null, incoming: string|null}>  $divergences
     */
    private function recordDivergences(array $divergences, Import $import): void
    {
        foreach ($divergences as $d) {
            SaleDivergence::query()->firstOrCreate(
                ['sale_id' => $d['sale']->id, 'field' => $d['field'], 'incoming_value' => $d['incoming']],
                ['import_id' => $import->id, 'stored_value' => $d['stored']],
            );
        }
    }
}
