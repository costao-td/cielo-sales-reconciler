<?php

use App\Http\Controllers\Settings\ProfileController;
use Illuminate\Support\Facades\Route;

// Configurações › Perfil só mostra o que vem do AD (R-62a). Não há edição nem exclusão da
// própria conta: a auditoria perderia o vínculo com quem marcou as vendas.
Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
});
