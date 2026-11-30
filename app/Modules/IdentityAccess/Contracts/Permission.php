<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Contracts;

/**
 * Catalogue des permissions (docs/05-roles-permissions.md §2).
 * Chaque phase y ajoute ses permissions, puis lance `php artisan sgdc:sync-permissions`
 * (appelé par une migration).
 */
enum Permission: string
{
    // Portée organisation
    case EstablishmentsCreate = 'establishments.create';

    // Portée établissement
    case EstablishmentView = 'establishment.view';
    case EstablishmentUpdate = 'establishment.update';
    case TeamView = 'team.view';
    case TeamInvite = 'team.invite';
    case TeamManage = 'team.manage';
    case RolesManage = 'roles.manage';
    case AuditView = 'audit.view';

    // Phase 2 — salle, tables, QR Codes (docs/06-salle-tables-qr.md §2)
    case FloorView = 'floor.view';
    case FloorManage = 'floor.manage';
    case TablesOperate = 'tables.operate';
    case QrManage = 'qr.manage';

    // Phase 3 — catalogue (docs/07-catalogue.md §2)
    case CatalogView = 'catalog.view';
    case CatalogManage = 'catalog.manage';
    case ProductsToggleAvailability = 'products.toggle_availability';
    case TaxesManage = 'taxes.manage';

    // Phase 4 — commandes (docs/08-commandes.md §2)
    case OrdersView = 'orders.view';
    case OrdersToggleAcceptance = 'orders.toggle_acceptance';

    public function scope(): PermissionScope
    {
        return match ($this) {
            self::EstablishmentsCreate => PermissionScope::Organization,
            default => PermissionScope::Establishment,
        };
    }

    /** @return list<self> */
    public static function forScope(PermissionScope $scope): array
    {
        return array_values(array_filter(self::cases(), fn (self $p): bool => $p->scope() === $scope));
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_map(fn (self $p): string => $p->value, self::cases());
    }
}
