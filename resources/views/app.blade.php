<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <link rel="icon" type="image/svg+xml" href="/images/favicon-costao.svg">
        <link rel="icon" type="image/png" href="/images/favicon-costao.png">

        @fonts
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Conferência Cielo') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans">
        <x-inertia::app />
    </body>
</html>
