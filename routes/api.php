<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\SystemStatusController;
use App\Modules\Analytics\Http\Controllers\ReportController;
use App\Modules\AuditSecurity\Http\Controllers\AuditLogController;
use App\Modules\Billing\Http\Controllers\InvoiceController;
use App\Modules\CashRegister\Http\Controllers\CashController;
use App\Modules\Catalog\Http\Controllers\CategoryController;
use App\Modules\Catalog\Http\Controllers\ProductController;
use App\Modules\Catalog\Http\Controllers\PublicMenuController;
use App\Modules\Catalog\Http\Controllers\StationController;
use App\Modules\Establishments\Http\Controllers\EstablishmentController;
use App\Modules\Establishments\Http\Controllers\EstablishmentSettingsController;
use App\Modules\Establishments\Http\Controllers\OrderAcceptanceController;
use App\Modules\FloorManagement\Http\Controllers\AreaController;
use App\Modules\FloorManagement\Http\Controllers\FloorServiceController;
use App\Modules\FloorManagement\Http\Controllers\PublicServiceRequestController;
use App\Modules\FloorManagement\Http\Controllers\TableController;
use App\Modules\FloorManagement\Http\Controllers\TableSessionController;
use App\Modules\IdentityAccess\Http\Controllers\AuthController;
use App\Modules\IdentityAccess\Http\Controllers\InvitationController;
use App\Modules\IdentityAccess\Http\Controllers\PublicInvitationController;
use App\Modules\IdentityAccess\Http\Controllers\RoleController;
use App\Modules\IdentityAccess\Http\Controllers\TeamController;
use App\Modules\Inventory\Http\Controllers\StockController;
use App\Modules\KitchenBar\Http\Controllers\StationAccessController;
use App\Modules\Messaging\Http\Controllers\ConversationController;
use App\Modules\Messaging\Http\Controllers\NotificationController;
use App\Modules\Operations\Http\Controllers\CustomerErasureController;
use App\Modules\Operations\Http\Controllers\HealthController;
use App\Modules\Ordering\Http\Controllers\OrderActionController;
use App\Modules\Ordering\Http\Controllers\OrderController;
use App\Modules\Ordering\Http\Controllers\PublicOrderController;
use App\Modules\Ordering\Http\Controllers\ServiceController;
use App\Modules\Ordering\Http\Controllers\StationTicketController;
use App\Modules\PricingTaxes\Http\Controllers\TaxRuleController;
use App\Modules\QrAccess\Http\Controllers\PublicQrController;
use App\Modules\QrAccess\Http\Controllers\QrCodeController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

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
    // Sans session ni cookie : le badge de connexion interroge l'état toutes les 30 s ; une
    // réponse partie avec l'ancienne session écraserait celle d'une connexion en cours.
    Route::get('system/status', SystemStatusController::class)
        ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->name('system.status');
    // docs/14 R178 : état détaillé pour la supervision, sur jeton (404 sinon). Sans session.
    Route::get('system/health', HealthController::class)
        ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->name('system.health');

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

    // Accès client par QR Code (cahier §4.1, §15.2). Limité par le limiteur « api » global.
    Route::prefix('public/qr/{token}')->name('public.qr.')->group(function (): void {
        Route::get('/', [PublicQrController::class, 'show'])->name('show');
        Route::post('session', [PublicQrController::class, 'startSession'])->name('session');
    });

    // Menu et commande du client (Phase 4) : session client obligatoire (cookie posé au scan).
    Route::prefix('public')->name('public.')->group(function (): void {
        Route::middleware('customer.session')->group(function (): void {
            Route::get('menu', PublicMenuController::class)->name('menu');
            Route::post('orders/quote', [PublicOrderController::class, 'quote'])->name('orders.quote');
            Route::post('orders', [PublicOrderController::class, 'store'])
                ->middleware('throttle:public-orders')->name('orders.store');
            Route::get('my-orders', [PublicOrderController::class, 'mine'])->name('orders.mine');

            // Demandes du client (Phase 6, D5) et canal temps réel de sa session.
            Route::get('service-requests', [PublicServiceRequestController::class, 'index'])->name('service-requests.index');
            Route::post('service-requests', [PublicServiceRequestController::class, 'store'])
                ->middleware('throttle:service-requests')->name('service-requests.store');
            Route::post('realtime-auth', [PublicServiceRequestController::class, 'realtimeAuth'])->name('realtime-auth');
        });

        // Suivi par jeton secret : utilisable même après expiration de la session client.
        Route::get('orders/{trackingToken}', [PublicOrderController::class, 'show'])
            ->where('trackingToken', '[A-Za-z0-9_-]{43}')->name('orders.show');
        // Autorisation du canal temps réel de suivi (R99), par le même jeton.
        Route::post('orders/{trackingToken}/realtime-auth', [PublicOrderController::class, 'realtimeAuth'])
            ->where('trackingToken', '[A-Za-z0-9_-]{43}')->name('orders.realtime-auth');

        // Échange client ↔ personnel sur une commande (Phase 9, R157 à R161), par le jeton de suivi.
        Route::get('orders/{trackingToken}/messages', [ConversationController::class, 'customerShow'])
            ->where('trackingToken', '[A-Za-z0-9_-]{43}')->name('orders.messages.index');
        Route::post('orders/{trackingToken}/messages', [ConversationController::class, 'customerSend'])
            ->where('trackingToken', '[A-Za-z0-9_-]{43}')->middleware('throttle:chat')->name('orders.messages.store');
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

                Route::get('settings', [EstablishmentSettingsController::class, 'show'])->name('settings.show');
                Route::patch('settings', [EstablishmentSettingsController::class, 'update'])->name('settings.update');
                Route::put('order-acceptance', OrderAcceptanceController::class)->name('order-acceptance');

                // --- Salle : zones, tables, sessions (Phase 2) ---
                Route::get('areas', [AreaController::class, 'index'])->name('areas.index');
                Route::post('areas', [AreaController::class, 'store'])->name('areas.store');
                Route::patch('areas/{area}', [AreaController::class, 'update'])->name('areas.update');
                Route::delete('areas/{area}', [AreaController::class, 'destroy'])->name('areas.destroy');

                Route::get('tables', [TableController::class, 'index'])->name('tables.index');
                Route::post('tables', [TableController::class, 'store'])->name('tables.store');
                Route::patch('tables/{table}', [TableController::class, 'update'])->name('tables.update');
                Route::delete('tables/{table}', [TableController::class, 'destroy'])->name('tables.destroy');
                Route::put('tables/{table}/status', [TableController::class, 'updateStatus'])->name('tables.status');
                Route::post('tables/{table}/sessions', [TableSessionController::class, 'store'])->name('tables.sessions.store');
                Route::post('table-sessions/{session}/close', [TableSessionController::class, 'close'])->name('table-sessions.close');

                // --- QR Codes (Phase 2) ---
                Route::get('qr-codes', [QrCodeController::class, 'index'])->name('qr-codes.index');
                Route::get('qr-codes/sheet', [QrCodeController::class, 'sheet'])->name('qr-codes.sheet');
                Route::post('qr-codes/printed', [QrCodeController::class, 'markPrinted'])->name('qr-codes.printed');
                Route::post('tables/{table}/qr-codes', [QrCodeController::class, 'store'])->name('tables.qr-codes.store');
                Route::get('qr-codes/{qrCode}/image', [QrCodeController::class, 'image'])->name('qr-codes.image');
                Route::delete('qr-codes/{qrCode}', [QrCodeController::class, 'destroy'])->name('qr-codes.destroy');

                // --- Catalogue (Phase 3) ---
                Route::get('preparation-stations', [StationController::class, 'index'])->name('stations.index');
                Route::post('preparation-stations', [StationController::class, 'store'])->name('stations.store');
                Route::patch('preparation-stations/{station}', [StationController::class, 'update'])->name('stations.update');
                Route::delete('preparation-stations/{station}', [StationController::class, 'destroy'])->name('stations.destroy');

                Route::get('tax-rules', [TaxRuleController::class, 'index'])->name('tax-rules.index');
                Route::post('tax-rules', [TaxRuleController::class, 'store'])->name('tax-rules.store');
                Route::patch('tax-rules/{taxRule}', [TaxRuleController::class, 'update'])->name('tax-rules.update');
                Route::delete('tax-rules/{taxRule}', [TaxRuleController::class, 'destroy'])->name('tax-rules.destroy');

                Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
                Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
                Route::patch('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
                Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
                Route::post('categories/{category}/image', [CategoryController::class, 'uploadImage'])->name('categories.image.store');
                Route::delete('categories/{category}/image', [CategoryController::class, 'deleteImage'])->name('categories.image.destroy');

                Route::get('products', [ProductController::class, 'index'])->name('products.index');
                Route::post('products', [ProductController::class, 'store'])->name('products.store');
                Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show');
                Route::patch('products/{product}', [ProductController::class, 'update'])->name('products.update');
                Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
                Route::put('products/{product}/availability', [ProductController::class, 'availability'])->name('products.availability');
                Route::put('products/{product}/options/{option}/availability', [ProductController::class, 'optionAvailability'])->name('products.options.availability');
                Route::post('products/{product}/image', [ProductController::class, 'uploadImage'])->name('products.image.store');
                Route::delete('products/{product}/image', [ProductController::class, 'deleteImage'])->name('products.image.destroy');

                // --- Commandes (Phase 4 : lecture ; Phase 5 : tableau et décisions) ---
                Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
                Route::get('orders/board', [OrderController::class, 'board'])->name('orders.board');
                Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
                Route::post('orders/{order}/accept', [OrderActionController::class, 'accept'])->name('orders.accept');
                Route::post('orders/{order}/reject', [OrderActionController::class, 'reject'])->name('orders.reject');
                Route::post('orders/{order}/hold', [OrderActionController::class, 'hold'])->name('orders.hold');
                Route::post('orders/{order}/resume', [OrderActionController::class, 'resume'])->name('orders.resume');
                Route::post('orders/{order}/cancel', [OrderActionController::class, 'cancel'])->name('orders.cancel');
                // Décision D7 : effacement sur demande des données d'un client (docs/15 R197).
                Route::post('orders/{order}/erase-customer-data', CustomerErasureController::class)->name('orders.erase-customer-data');
                Route::put('orders/{order}/priority', [OrderActionController::class, 'priority'])->name('orders.priority');

                // --- Postes de préparation, KDS (Phase 5) ---
                Route::get('kds/stations', [StationAccessController::class, 'index'])->name('kds.stations.index');
                Route::put('kds/stations/{station}/members', [StationAccessController::class, 'updateMembers'])->name('kds.stations.members');
                Route::get('kds/stations/{station}/tickets', [StationTicketController::class, 'index'])->name('kds.stations.tickets');
                Route::post('kds/tickets/{ticket}/start', [StationTicketController::class, 'start'])->name('kds.tickets.start');
                Route::post('kds/tickets/{ticket}/ready', [StationTicketController::class, 'ready'])->name('kds.tickets.ready');
                Route::post('kds/tickets/{ticket}/items/{item}/ready', [StationTicketController::class, 'readyItem'])->name('kds.tickets.items.ready');

                // --- Salle et livraison (Phase 6) ---
                Route::get('service/orders', [ServiceController::class, 'index'])->name('service.orders');
                Route::post('orders/{order}/assign', [ServiceController::class, 'assign'])->name('orders.assign');
                Route::post('orders/{order}/pick-up', [ServiceController::class, 'pickUp'])->name('orders.pick-up');
                Route::post('orders/{order}/deliver', [ServiceController::class, 'deliver'])->name('orders.deliver');
                Route::post('orders/{order}/issues', [ServiceController::class, 'reportIssue'])->name('orders.issues.store');
                Route::post('order-issues/{issue}/resolve', [ServiceController::class, 'resolveIssue'])->name('order-issues.resolve');

                Route::get('floor/overview', [FloorServiceController::class, 'overview'])->name('floor.overview');
                Route::get('service-requests', [FloorServiceController::class, 'requests'])->name('service-requests.index');
                Route::post('service-requests/{serviceRequest}/acknowledge', [FloorServiceController::class, 'acknowledge'])->name('service-requests.acknowledge');
                Route::post('service-requests/{serviceRequest}/resolve', [FloorServiceController::class, 'resolve'])->name('service-requests.resolve');

                Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
                Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
                Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

                // --- Finance (Phase 7) : additions, paiements, caisse, rapports ---
                Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
                Route::post('invoices', [InvoiceController::class, 'prepare'])->name('invoices.prepare');
                Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
                Route::post('invoices/{invoice}/settle', [InvoiceController::class, 'settle'])->name('invoices.settle');
                Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
                Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'pay'])->name('invoices.payments.store');
                Route::post('payments/{payment}/void', [InvoiceController::class, 'voidPayment'])->name('payments.void');
                Route::post('payments/{payment}/refunds', [InvoiceController::class, 'refund'])->name('payments.refunds.store');

                Route::get('cash/current', [CashController::class, 'current'])->name('cash.current');
                Route::get('cash/sessions', [CashController::class, 'index'])->name('cash.sessions.index');
                Route::post('cash/sessions', [CashController::class, 'open'])->name('cash.sessions.open');
                Route::get('cash/sessions/{cashSession}', [CashController::class, 'show'])->name('cash.sessions.show');
                Route::post('cash/sessions/{cashSession}/close', [CashController::class, 'close'])->name('cash.sessions.close');
                Route::post('cash/movements', [CashController::class, 'movement'])->name('cash.movements.store');

                Route::get('reports/summary', [ReportController::class, 'period'])->name('reports.summary');
                Route::get('dashboard', [ReportController::class, 'dashboard'])->name('dashboard');

                // --- Gestion enrichie (Phase 9) : échanges, stocks, performance, exports ---
                Route::get('conversations', [ConversationController::class, 'index'])->name('conversations.index');
                Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
                Route::post('conversations/{conversation}/messages', [ConversationController::class, 'reply'])->name('conversations.messages.store');
                Route::post('conversations/{conversation}/close', [ConversationController::class, 'close'])->name('conversations.close');
                Route::post('conversations/{conversation}/reopen', [ConversationController::class, 'reopen'])->name('conversations.reopen');

                Route::get('stock-items', [StockController::class, 'index'])->name('stock-items.index');
                Route::post('stock-items', [StockController::class, 'store'])->name('stock-items.store');
                Route::patch('stock-items/{item}', [StockController::class, 'update'])->name('stock-items.update');
                Route::get('stock-items/{item}/movements', [StockController::class, 'movements'])->name('stock-items.movements.index');
                Route::post('stock-items/{item}/movements', [StockController::class, 'move'])->name('stock-items.movements.store');
                Route::post('stock-counts', [StockController::class, 'count'])->name('stock-counts.store');

                Route::get('reports/performance', [ReportController::class, 'performance'])->name('reports.performance');
                Route::get('exports/{type}', [ReportController::class, 'export'])
                    ->where('type', 'sales|payments|cash')->middleware('throttle:10,1')->name('exports.show');
            });
    });
});
