<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\KitchenBar\Contracts\StationAccess;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| Canaux privés du personnel (cahier §15.3 ; docs/09-operations-temps-reel.md R99)
|--------------------------------------------------------------------------
| Autorisation : POST /api/v1/broadcasting/auth (session du personnel).
| Les canaux du client ne sont PAS déclarés ici : « tracking.{commande} » est autorisé
| par son jeton de suivi (POST /api/v1/public/orders/{jeton}/realtime-auth), et
| « customer-session.{id} » par son cookie de session client (POST /api/v1/public/realtime-auth).
| Tout canal non déclaré est refusé.
*/

Broadcast::channel('establishment.{establishmentId}.orders', function (Authenticatable $user, string $establishmentId): bool {
    $userId = (string) $user->getAuthIdentifier();
    $authorizer = app(Authorizer::class);

    return Str::isUuid($establishmentId)
        && $authorizer->hasAccess($userId, $establishmentId)
        && $authorizer->can($userId, Permission::OrdersView, $establishmentId);
});

// Phase 6 : salle (plan, commandes à servir, demandes des clients ; R126).
Broadcast::channel('establishment.{establishmentId}.floor', function (Authenticatable $user, string $establishmentId): bool {
    $userId = (string) $user->getAuthIdentifier();
    $authorizer = app(Authorizer::class);

    return Str::isUuid($establishmentId)
        && $authorizer->hasAccess($userId, $establishmentId)
        && $authorizer->can($userId, Permission::FloorView, $establishmentId);
});

// R125 : notifications personnelles, pour leur seul destinataire.
Broadcast::channel('user.{userId}', fn (Authenticatable $user, string $userId): bool => (string) $user->getAuthIdentifier() === $userId);

Broadcast::channel('establishment.{establishmentId}.station.{stationId}', function (Authenticatable $user, string $establishmentId, string $stationId): bool {
    $userId = (string) $user->getAuthIdentifier();

    // R97 : même règle que l'écran du poste. Un poste d'un autre établissement n'est
    // jamais attribué à cet établissement : l'attribution est filtrée par établissement.
    return Str::isUuid($establishmentId) && Str::isUuid($stationId)
        && app(Authorizer::class)->hasAccess($userId, $establishmentId)
        && app(StationAccess::class)->canView($userId, $establishmentId, $stationId);
});
