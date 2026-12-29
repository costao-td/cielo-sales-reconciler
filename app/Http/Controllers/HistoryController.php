<?php

namespace App\Http\Controllers;

use App\Cielo\SalesDay;
use App\Cielo\SalesHistory;
use App\Enums\Shift;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Histórico permanente por data de venda Cielo (R-40 a R-44).
 */
class HistoryController extends Controller
{
    /** Lista de datas e, quando há filtro, a busca em todas as datas. */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['pendente', 'lancado'])],
            'shift' => ['nullable', Rule::enum(Shift::class)],
        ]);

        $text = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? null;
        $shift = isset($filters['shift']) ? Shift::from($filters['shift']) : null;
        $searching = $text !== '' || $status !== null || $shift !== null;

        $search = null;
        if ($searching) {
            $result = SalesHistory::search($text, $status, $shift);
            $search = [
                ...$result,
                'sales' => SaleResource::collection($result['sales'])->resolve($request),
            ];
        }

        return Inertia::render('history/index', [
            'days' => SalesHistory::days(),
            'activeDate' => Sale::activeDate(),
            'filters' => ['q' => $text, 'status' => $status, 'shift' => $shift?->value],
            'search' => $search,
            'searchLimit' => SalesHistory::SEARCH_LIMIT,
        ]);
    }

    /** Uma data: conferência tardia e mesclagem de planilha revisada (R-42). */
    public function show(Request $request, string $date): Response
    {
        abort_unless(SalesDay::isDate($date), 404);
        $sales = SalesDay::sales($date);
        abort_if($sales->isEmpty(), 404, 'Data não encontrada no histórico.');

        return Inertia::render('history/show', [
            'date' => $date,
            'activeDate' => Sale::activeDate(),
            'sales' => SaleResource::collection($sales)->resolve($request),
            'totals' => SalesDay::totals($date),
            'can' => [
                'import' => $request->user()->can('import', Sale::class),
            ],
        ]);
    }
}
