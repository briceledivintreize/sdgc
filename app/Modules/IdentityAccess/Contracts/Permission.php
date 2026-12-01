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

    // Phase 5 — opérations temps réel (docs/09-operations-temps-reel.md §2)
    case OrdersAccept = 'orders.accept';
    case OrdersHold = 'orders.hold';
    case OrdersPrioritize = 'orders.prioritize';
    case OrdersCancel = 'orders.cancel';
    case KdsOperate = 'kds.operate';
    case KdsAllStations = 'kds.all_stations';

    // Phase 6 — salle et livraison (docs/10-salle-livraison.md §2)
    case DeliveryAssign = 'delivery.assign';
    case DeliveryConfirm = 'delivery.confirm';
    case ServiceRequestsHandle = 'service_requests.handle';

    // Phase 7 — finance (docs/11-finance.md §2)
    case BillingView = 'billing.view';
    case PaymentsRecord = 'payments.record';
    case PaymentsCorrect = 'payments.correct';
    case CashOperate = 'cash.operate';
    case ReportsView = 'reports.view';

    // Phase 9 — chat, stocks et analytics (docs/13-chat-stocks-analytics.md §2)
    case MessagesHandle = 'messages.handle';
    case InventoryView = 'inventory.view';
    case InventoryMove = 'inventory.move';
    case InventoryManage = 'inventory.manage';
    case ReportsExport = 'reports.export';

    // Décision D7 — effacement sur demande des données d'un client (docs/15 R197)
    case CustomersErase = 'customers.erase';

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
