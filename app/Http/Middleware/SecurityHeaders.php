<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos de segurança em todas as respostas (R-65). HSTS e CSP ficam para quando
 * existir o endereço HTTPS de produção (ver docs/11-docker-e-deploy.md).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Outro site não pode abrir o app dentro de um quadro (iframe) e induzir cliques.
        $response->headers->set('X-Frame-Options', 'DENY');
        // O navegador usa o tipo de arquivo informado pelo servidor, sem tentar adivinhar.
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Links para fora do app não levam o endereço interno da página.
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }
}
