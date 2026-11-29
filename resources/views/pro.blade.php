<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1c1917">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }} — Espace professionnel</title>
    @vite('resources/js/pro/main.ts')
</head>
<body class="min-h-dvh bg-stone-100 text-stone-900 antialiased">
    <div id="app"></div>
    <noscript>Activez JavaScript pour utiliser l’espace professionnel.</noscript>
</body>
</html>
