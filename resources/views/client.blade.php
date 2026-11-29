<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f766e">
    <meta name="robots" content="noindex">
    <title>{{ config('app.name') }}</title>
    {{-- Bundle client minimal : aucune police externe, aucun code des interfaces internes. --}}
    @vite('resources/js/client/main.ts')
</head>
<body class="min-h-dvh bg-stone-50 text-stone-900 antialiased">
    <div id="app"></div>
    <noscript>Activez JavaScript pour consulter le menu et commander.</noscript>
</body>
</html>
