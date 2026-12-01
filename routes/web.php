<?php

declare(strict_types=1);

use App\Modules\Catalog\Http\Controllers\MediaController;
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

// Accès par QR Code. Le jeton est opaque, résolu par l'API (docs/06-salle-tables-qr.md).
// Accueil de l'application client installée (docs/12 R146) : scanner, commandes récentes.
Route::view('/q', 'client')->name('client.home');

Route::view('/q/{token}', 'client')
    ->where('token', '[A-Za-z0-9_-]{16,128}')
    ->name('client.qr');

// Pages du parcours client après le scan (Phase 4) : menu, panier, mes commandes.
Route::view('/q/{token}/{page}', 'client')
    ->where(['token' => '[A-Za-z0-9_-]{16,128}', 'page' => 'menu|panier|commandes'])
    ->name('client.qr.page');

// Suivi d'une commande par son jeton de suivi (Phase 4).
Route::view('/o/{trackingToken}', 'client')
    ->where('trackingToken', '[A-Za-z0-9_-]{16,128}')
    ->name('client.tracking');

// Diagnostic réseau du prototype Edge (docs/16 R194) : contrôles techniques, aucune donnée.
Route::view('/diagnostic-reseau', 'client')->name('client.diagnostic');

// Images du catalogue (R63) : uniquement des fichiers WebP du dossier catalog/.
Route::get('/media/{path}', MediaController::class)
    ->where('path', 'catalog/[0-9a-f-]{36}/(product|category)-[0-9a-f-]{36}-[a-z0-9]{8}-(1200|400)\.webp')
    ->name('media');

Route::view('/pro/{path?}', 'pro')
    ->where('path', '.*')
    ->name('pro');
