<?php

it('R-65 toda resposta leva os cabeçalhos de segurança', function (string $url, int $status) {
    $this->get($url)
        ->assertStatus($status)
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'same-origin');
})->with([
    'página de login' => ['/login', 200],
    'página de erro' => ['/pagina-que-nao-existe', 404],
]);
