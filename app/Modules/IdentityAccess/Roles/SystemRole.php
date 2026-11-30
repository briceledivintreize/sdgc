<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Roles;

use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\PermissionScope;

/**
 * Rôles système du cahier §11.2 (docs/05-roles-permissions.md §3).
 * L'administrateur plateforme n'est pas un rôle d'établissement (hors Phase 1).
 */
enum SystemRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case FloorManager = 'floor_manager';
    case Waiter = 'waiter';
    case Kitchen = 'kitchen';
    case Bar = 'bar';
    case Cashier = 'cashier';
    case StockManager = 'stock_manager';
    case Auditor = 'auditor';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Propriétaire',
            self::Manager => 'Gérant',
            self::FloorManager => 'Responsable de salle',
            self::Waiter => 'Serveur',
            self::Kitchen => 'Cuisine',
            self::Bar => 'Bar',
            self::Cashier => 'Caissier',
            self::StockManager => 'Gestionnaire de stock',
            self::Auditor => 'Auditeur (lecture seule)',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Accès à toute l’organisation, ses établissements et ses paramètres.',
            self::Manager => 'Supervision complète de l’établissement.',
            self::FloorManager => 'Tables, serveurs, commandes et suivi de salle.',
            self::Waiter => 'Commandes assignées, demandes clients, livraison.',
            self::Kitchen => 'Commandes et lignes routées vers la cuisine.',
            self::Bar => 'Commandes et lignes routées vers le bar.',
            self::Cashier => 'Additions, encaissements et caisse.',
            self::StockManager => 'Produits, ingrédients et inventaires.',
            self::Auditor => 'Consultation autorisée, sans modification.',
        };
    }

    public function scope(): PermissionScope
    {
        return $this === self::Owner ? PermissionScope::Organization : PermissionScope::Establishment;
    }

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Manager => Permission::forScope(PermissionScope::Establishment),
            self::FloorManager => [
                Permission::EstablishmentView, Permission::TeamView,
                Permission::FloorView, Permission::FloorManage, Permission::TablesOperate, Permission::QrManage,
                Permission::CatalogView, Permission::ProductsToggleAvailability,
                Permission::OrdersView, Permission::OrdersToggleAcceptance,
                Permission::OrdersAccept, Permission::OrdersHold, Permission::OrdersPrioritize, Permission::OrdersCancel,
                Permission::KdsAllStations,
                Permission::DeliveryAssign, Permission::DeliveryConfirm, Permission::ServiceRequestsHandle,
                Permission::BillingView, Permission::PaymentsRecord, Permission::MessagesHandle,
            ],
            self::Waiter => [
                Permission::EstablishmentView, Permission::FloorView, Permission::TablesOperate,
                Permission::CatalogView, Permission::ProductsToggleAvailability, Permission::OrdersView,
                Permission::DeliveryConfirm, Permission::ServiceRequestsHandle, Permission::BillingView,
                Permission::MessagesHandle,
            ],
            self::Cashier => [
                Permission::EstablishmentView, Permission::FloorView, Permission::TablesOperate, Permission::CatalogView, Permission::OrdersView,
                Permission::ServiceRequestsHandle, Permission::BillingView, Permission::PaymentsRecord, Permission::CashOperate,
            ],
            self::Auditor => [
                Permission::EstablishmentView, Permission::TeamView, Permission::AuditView, Permission::FloorView, Permission::CatalogView,
                Permission::OrdersView, Permission::BillingView, Permission::ReportsView, Permission::InventoryView,
            ],
            self::Kitchen, self::Bar => [
                Permission::EstablishmentView, Permission::CatalogView, Permission::ProductsToggleAvailability, Permission::OrdersView,
                Permission::KdsOperate, Permission::InventoryView, Permission::InventoryMove,
            ],
            self::StockManager => [
                Permission::EstablishmentView, Permission::CatalogView, Permission::CatalogManage, Permission::ProductsToggleAvailability,
                Permission::InventoryView, Permission::InventoryMove, Permission::InventoryManage,
            ],
        };
    }
}
