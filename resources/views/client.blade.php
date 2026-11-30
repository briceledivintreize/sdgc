<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f766e">
    {{-- PWA (docs/12-pwa-reseau.md R146) : manifeste et icône, sans ressource externe. --}}
    <link rel="manifest" href="/manifest-client.json">
    <link rel="icon" type="image/png" href="/icons/client-192.png">
    <link rel="apple-touch-icon" href="/icons/client-192.png">
    <meta name="robots" content="noindex">
    <title>{{ config('app.name') }}</title>
    {{-- Bundle client minimal : aucune police externe, aucun code des interfaces internes. --}}
    {{-- Temps réel (R99) : clé PUBLIQUE et adresse du serveur, lues à l'exécution. Jamais de secret. --}}
    @if ($realtime = \App\Support\Realtime\Realtime::clientConfig())
    <meta name="sgdc-realtime" content="{{ json_encode($realtime) }}">
    @endif
    @vite('resources/js/client/main.ts')
</head>
<body class="min-h-dvh bg-stone-50 text-stone-900 antialiased">
    <div id="app"></div>
    <noscript>Activez JavaScript pour consulter le menu et commander.</noscript>
</body>
</html>
