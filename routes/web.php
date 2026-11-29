<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Points d'entrée des deux applications (docs/01-architecture.md §2)
|--------------------------------------------------------------------------
| « client » : clients finaux, sans compte, mobile d'abord, bundle minimal.
| « pro »    : personnel (opérations + gestion) et administration plateforme.
| Les deux bundles sont construits séparément : le client ne reçoit jamais le
| code des interfaces internes (cahier §0.1 r.12).
*/

Route::redirect('/', '/pro');

// Accès par QR Code. Le jeton est opaque ; sa résolution arrive en Phase 2.
Route::view('/q/{token}', 'client')
    ->where('token', '[A-Za-z0-9_-]{16,128}')
    ->name('client.qr');

// Suivi d'une commande par son jeton de suivi (Phase 4).
Route::view('/o/{trackingToken}', 'client')
    ->where('trackingToken', '[A-Za-z0-9_-]{16,128}')
    ->name('client.tracking');

Route::view('/pro/{path?}', 'pro')
    ->where('path', '.*')
    ->name('pro');
