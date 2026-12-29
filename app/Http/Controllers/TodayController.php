<?php

namespace App\Http\Controllers;

use App\Cielo\BusinessDay;
use App\Cielo\SalesDay;
use App\Http\Resources\SaleResource;
use App\Models\Import;
use App\Models\Sale;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tela "Hoje": vendas da data Cielo mais recente (R-11).
 */
class TodayController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $activeDate = Sale::activeDate();
        $sales = $activeDate === null ? collect() : SalesDay::sales($activeDate);

        $latestImport = Import::query()->latest('id')->first();
        $importsToday = Import::query()->where('created_at', '>=', BusinessDay::startOf(now()))->count();

        return Inertia::render('today', [
            'activeDate' => $activeDate,
            'sales' => SaleResource::collection($sales)->resolve($request),
            'totals' => SalesDay::totals($activeDate),
            'pendingBefore' => $this->pendingBefore($activeDate),
            'latestImport' => $latestImport === null ? null : [
                'id' => $latestImport->id,
                'filename' => $latestImport->filename,
                'user_name' => $latestImport->user_name,
                'shift' => $latestImport->shift?->value,
                'ignored_count' => $latestImport->ignored_count,
                'created_at' => $latestImport->created_at->toIso8601String(),
            ],
            'importsToday' => $importsToday,
            'can' => [
                'import' => $request->user()->can('import', Sale::class),
            ],
        ]);
    }

    /**
     * Pendências que ficaram em datas anteriores à de "Hoje" (R-15a).
     *
     * @return array{count: int, amount: string, oldest_date: string|null}
     */
    private function pendingBefore(?string $activeDate): array
    {
        $row = Sale::query()
            ->pending()
            ->whereDate('sale_date', '<', $activeDate ?? '1900-01-01')
            ->selectRaw('COUNT(*) AS c, COALESCE(SUM(gross_amount), 0) AS amount, MIN(sale_date) AS oldest')
            ->toBase()
            ->first();

        return [
            'count' => (int) $row->c,
            'amount' => SalesDay::money($row->amount),
            'oldest_date' => $row->oldest === null ? null : substr((string) $row->oldest, 0, 10),
        ];
    }
}
