<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Primeiro da fila: envolve todos os outros, então vale para toda resposta,
        // inclusive páginas de erro e o download da exportação.
        $middleware->prepend(SecurityHeaders::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Ação negada dentro da tela (ex.: desmarcar venda de outro turno): volta para a
        // página com um aviso, em vez de abrir uma página de erro. Fora do Inertia, segue 403.
        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            if (! $request->header('X-Inertia') || $request->isMethod('GET')) {
                return null;
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage() ?: 'Ação não permitida.']);

            return back(303);
        });

        // Sessão expirada (ex.: o computador hibernou com a tela aberta): em vez da página
        // "419", volta para a tela, que leva ao login. Cobre a saída automática (R-68).
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            return $response->getStatusCode() === 419 && $request->header('X-Inertia')
                ? back(303)
                : $response;
        });
    })->create();
