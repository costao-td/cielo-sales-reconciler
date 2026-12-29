<?php

namespace App\Http\Controllers;

use App\Cielo\SaleReconciler;
use App\Models\Sale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Marcar (POST) e desmarcar (DELETE) uma venda como lançada no PMS (R-30, R-31).
 * As permissões são conferidas dentro do SaleReconciler, com a linha travada.
 */
class ReconciliationController extends Controller
{
    public function store(Request $request, Sale $sale, SaleReconciler $reconciler): RedirectResponse
    {
        $reconciler->reconcile($sale, $request->user());

        return back(fallback: route('today'));
    }

    public function destroy(Request $request, Sale $sale, SaleReconciler $reconciler): RedirectResponse
    {
        $reconciler->unreconcile($sale, $request->user());

        return back(fallback: route('today'));
    }
}
