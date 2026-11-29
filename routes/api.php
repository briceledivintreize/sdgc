<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\SystemStatusController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API versionnée — /api/v1 (cahier §15.1)
|--------------------------------------------------------------------------
| Les routes de chaque module sont ajoutées ici au fil des phases :
|   /api/v1/public/...                          accès client (jetons publics)
|   /api/v1/establishments/{establishment}/...  personnel (contexte tenant)
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('system/status', SystemStatusController::class)->name('system.status');
});
