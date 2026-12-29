<?php

use App\Http\Controllers\HistoryController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ReconciliationController;
use App\Http\Controllers\SalesExportController;
use App\Http\Controllers\TodayController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/hoje')->name('home');

// Tela de login. O POST /login é do Fortify, que confere a senha no AD (FortifyServiceProvider).
Route::inertia('login', 'auth/login')->middleware('guest')->name('login');

Route::middleware(['auth'])->group(function () {
    Route::get('hoje', TodayController::class)->name('today');

    Route::get('historico', [HistoryController::class, 'index'])->name('history.index');
    Route::get('historico/{date}', [HistoryController::class, 'show'])->name('history.show');

    Route::post('importacoes', [ImportController::class, 'store'])->name('imports.store');

    Route::get('vendas/exportar/{date}', SalesExportController::class)->name('sales.export');

    Route::post('vendas/{sale}/conferencia', [ReconciliationController::class, 'store'])
        ->name('sales.reconciliation.store');
    Route::delete('vendas/{sale}/conferencia', [ReconciliationController::class, 'destroy'])
        ->name('sales.reconciliation.destroy');
});

require __DIR__.'/settings.php';
