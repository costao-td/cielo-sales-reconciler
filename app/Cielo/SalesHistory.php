<?php

namespace App\Cielo;

use App\Enums\Shift;
use App\Models\Sale;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Histórico: resumo por data de venda (R-41) e busca em todas as datas (R-43).
 * Portado de list_history_days e search_history (5588ba1:backend/storage.py#L1417).
 */
final class SalesHistory
{
    public const SEARCH_LIMIT = 200;

    /** @return array<int, array<string, mixed>> uma linha por data, da mais recente para a mais antiga */
    public static function days(): array
    {
        $rows = Sale::query()
            ->selectRaw('sale_date')
            ->selectRaw('COUNT(*) AS total_count')
            ->selectRaw('COUNT(reconciled_at) AS done_count')
            ->selectRaw('SUM(gross_amount) AS total_amount')
            ->selectRaw('COALESCE(SUM(CASE WHEN reconciled_at IS NOT NULL THEN gross_amount END), 0) AS done_amount')
            ->selectRaw('COUNT(*) FILTER (WHERE reconciled_shift = ?) AS faturamento_count', [Shift::Faturamento->value])
            ->selectRaw('COUNT(*) FILTER (WHERE reconciled_shift = ?) AS recepcao_count', [Shift::Recepcao->value])
            ->selectRaw('COUNT(*) FILTER (WHERE reconciled_shift = ?) AS admin_count', [Shift::Admin->value])
            ->selectRaw('MAX(updated_at) AS updated_at')
            ->groupBy('sale_date')
            ->orderByDesc('sale_date')
            ->toBase()
            ->get();

        return $rows->map(fn ($r) => [
            'date' => substr((string) $r->sale_date, 0, 10),
            'total_count' => (int) $r->total_count,
            'done_count' => (int) $r->done_count,
            'pending_count' => (int) $r->total_count - (int) $r->done_count,
            'total_amount' => SalesDay::money($r->total_amount),
            'done_amount' => SalesDay::money($r->done_amount),
            'pending_amount' => SalesDay::money(BigDecimal::of((string) $r->total_amount)->minus((string) $r->done_amount)),
            'by_shift' => [
                Shift::Faturamento->value => (int) $r->faturamento_count,
                Shift::Recepcao->value => (int) $r->recepcao_count,
                Shift::Admin->value => (int) $r->admin_count,
            ],
            'updated_at' => $r->updated_at === null ? null : (new \DateTimeImmutable((string) $r->updated_at))->format(DATE_ATOM),
        ])->values()->all();
    }

    /**
     * Busca por texto (data, TID, forma de pagamento, bandeira, valor, quem lançou,
     * turno, status), com filtros de status e turno.
     *
     * @return array{sales: Collection<int, Sale>, total_matched: int, truncated: bool, total_amount: string, done_count: int, pending_count: int}
     */
    public static function search(string $text, ?string $status, ?Shift $shift): array
    {
        $query = Sale::query();
        self::applyFilters($query, trim($text), $status, $shift);

        $agg = (clone $query)
            ->selectRaw('COUNT(*) AS c, COUNT(reconciled_at) AS done, COALESCE(SUM(gross_amount), 0) AS amount')
            ->toBase()
            ->first();

        $sales = $query
            ->with('divergences')
            ->orderByDesc('sale_date')
            ->orderBy('import_id')
            ->orderBy('id')
            ->limit(self::SEARCH_LIMIT)
            ->get();

        return [
            'sales' => $sales,
            'total_matched' => (int) $agg->c,
            'truncated' => (int) $agg->c > $sales->count(),
            'total_amount' => SalesDay::money($agg->amount),
            'done_count' => (int) $agg->done,
            'pending_count' => (int) $agg->c - (int) $agg->done,
        ];
    }

    /** @param Builder<Sale> $query */
    private static function applyFilters(Builder $query, string $text, ?string $status, ?Shift $shift): void
    {
        if ($status === 'pendente') {
            $query->whereNull('reconciled_at');
        } elseif ($status === 'lancado') {
            $query->whereNotNull('reconciled_at');
        }

        if ($shift !== null) {
            $query->where('reconciled_shift', $shift->value);
        }

        if ($text === '') {
            return;
        }

        // % e _ digitados são texto, não curingas do LIKE (R-44).
        $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text).'%';

        $query->where(function (Builder $q) use ($text, $pattern) {
            $q->whereRaw(self::searchableText()." ILIKE ? ESCAPE '\\'", [$pattern]);

            // "1.850,00" ou "R$ 1850" também encontram a venda pelo valor exato.
            if (preg_match('/^(R\$\s*)?[\d.,]*\d[\d.,]*$/i', $text)) {
                $q->orWhere('gross_amount', BrazilianMoney::parse($text));
            }
        });
    }

    /**
     * Texto de cada venda usado na busca: as colunas como aparecem na tela.
     *
     * @return literal-string
     */
    private static function searchableText(): string
    {
        return "concat_ws(' ',
            to_char(sale_date, 'DD/MM/YYYY'),
            to_char(sale_time, 'HH24:MI'),
            tid,
            payment_method,
            card_brand,
            installments::text,
            replace(gross_amount::text, '.', ','),
            reconciled_by_name,
            reconciled_shift,
            CASE WHEN reconciled_at IS NULL THEN 'pendente' ELSE 'lançado lancado' END
        )";
    }
}
