<?php

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

// A proteção CSRF não roda nos testes; esta rota simula o erro que ela dá quando a
// sessão já expirou (ex.: o computador hibernou com a tela aberta).
beforeEach(function () {
    Route::post('_teste/sessao-expirada', fn () => throw new TokenMismatchException);
});

it('R-68 envio com a sessão expirada volta para a tela em vez da página 419', function () {
    $this->from(route('today'))
        ->post('_teste/sessao-expirada', [], ['X-Inertia' => 'true'])
        ->assertStatus(303)
        ->assertRedirect(route('today'));
});

it('fora do Inertia, a sessão expirada continua respondendo 419', function () {
    $this->post('_teste/sessao-expirada')->assertStatus(419);
});
