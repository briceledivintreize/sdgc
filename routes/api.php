<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\SystemStatusController;
use App\Modules\AuditSecurity\Http\Controllers\AuditLogController;
use App\Modules\Establishments\Http\Controllers\EstablishmentController;
use App\Modules\IdentityAccess\Http\Controllers\AuthController;
use App\Modules\IdentityAccess\Http\Controllers\InvitationController;
use App\Modules\IdentityAccess\Http\Controllers\PublicInvitationController;
use App\Modules\IdentityAccess\Http\Controllers\RoleController;
use App\Modules\IdentityAccess\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API versionnée — /api/v1 (cahier §15.1)
|--------------------------------------------------------------------------
|   /api/v1/public/...                          parcours publics (jetons secrets)
|   /api/v1/establishments/{establishment}/...  personnel, contexte tenant vérifié
|                                               par « establishment.context » (404 si
|                                               inaccessible), puis permission par action.
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('system/status', SystemStatusController::class)->name('system.status');

    // --- Authentification du personnel (session Sanctum) -----------------------
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:auth')->name('register');
        Route::post('login', [AuthController::class, 'login'])->name('login');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');
            Route::get('me', [AuthController::class, 'me'])->name('me');
        });
    });

    // --- Parcours publics ---------------------------------------------------------
    Route::prefix('public')->name('public.')->middleware('throttle:auth')->group(function (): void {
        Route::get('invitations/{token}', [PublicInvitationController::class, 'show'])->name('invitations.show');
        Route::post('invitations/{token}/register', [PublicInvitationController::class, 'register'])->name('invitations.register');
    });

    // --- Personnel connecté -------------------------------------------------------
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('invitations/{token}/accept', [PublicInvitationController::class, 'accept'])
            ->middleware('throttle:auth')->name('invitations.accept');

        Route::get('establishments', [EstablishmentController::class, 'index'])->name('establishments.index');
        Route::post('establishments', [EstablishmentController::class, 'store'])->name('establishments.store');

        Route::prefix('establishments/{establishment}')
            ->middleware('establishment.context')
            ->name('establishments.')
            ->group(function (): void {
                Route::get('/', [EstablishmentController::class, 'show'])->name('show');
                Route::patch('/', [EstablishmentController::class, 'update'])->name('update');

                Route::get('members', [TeamController::class, 'index'])->name('members.index');
                Route::put('members/{user}/roles', [TeamController::class, 'updateRoles'])->name('members.roles');
                Route::put('members/{user}/status', [TeamController::class, 'updateStatus'])->name('members.status');

                Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
                Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
                Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
                Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

                Route::get('invitations', [InvitationController::class, 'index'])->name('invitations.index');
                Route::post('invitations', [InvitationController::class, 'store'])->name('invitations.store');
                Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');

                Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
            });
    });
});
