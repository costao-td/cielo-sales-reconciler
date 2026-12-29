<?php

namespace App\Cielo;

use App\Enums\Shift;
use App\Models\Sale;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;

/**
 * Vendas e totais de uma data de venda Cielo. Usado pela tela "Hoje" e pelo
 * detalhe de uma data no Histórico, que mostram o mesmo conteúdo.
 */
final class SalesDay
{
    /** @return Collection<int, Sale> na ordem em que foram importadas */
    public static function sales(string $date): Collection
    {
        return Sale::query()
            ->whereDate('sale_date', $date)
            ->with('divergences')
            ->orderBy('import_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * Somas feitas no banco, em decimal exato (R-50).
     *
     * @return array<string, mixed>
     */
    public static function totals(?string $date): array
    {
        $row = Sale::query()
            ->whereDate('sale_date', $date ?? '1900-01-01')
            ->selectRaw('COUNT(*) AS total_count')
            ->selectRaw('COALESCE(SUM(gross_amount), 0) AS total_amount')
            ->selectRaw('COUNT(reconciled_at) AS done_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN reconciled_at IS NOT NULL THEN gross_amount END), 0) AS done_amount')
            ->selectRaw('COUNT(*) FILTER (WHERE reconciled_shift = ?) AS faturamento_count', [Shift::Faturamento->value])
            ->selectRaw('COUNT(*) FILTER (WHERE reconciled_shift = ?) AS recepcao_count', [Shift::Recepcao->value])
            ->selectRaw('COUNT(*) FILTER (WHERE reconciled_shift = ?) AS admin_count', [Shift::Admin->value])
            ->toBase()
            ->first();

        $doneCount = (int) $row->done_count;
        $totalCount = (int) $row->total_count;

        return [
            'total_count' => $totalCount,
            'total_amount' => self::money($row->total_amount),
            'done_count' => $doneCount,
            'done_amount' => self::money($row->done_amount),
            'pending_count' => $totalCount - $doneCount,
            'pending_amount' => self::money(BigDecimal::of((string) $row->total_amount)->minus((string) $row->done_amount)),
            'by_shift' => [
                Shift::Faturamento->value => (int) $row->faturamento_count,
                Shift::Recepcao->value => (int) $row->recepcao_count,
                Shift::Admin->value => (int) $row->admin_count,
            ],
        ];
    }

    /** "AAAA-MM-DD" que existe no calendário (31/02 não passa). */
    public static function isDate(string $date): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** Valor decimal do banco como string com 2 casas, sem passar por float. */
    public static function money(mixed $value): string
    {
        return (string) BigDecimal::of((string) $value)->toScale(2);
    }
}
