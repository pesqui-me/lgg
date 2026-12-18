<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

/**
 * Rôles du personnel. Les rôles d'organisation couvrent toutes les succursales ;
 * les autres sont attribués succursale par succursale.
 */
enum Role: string
{
    case Owner = 'owner';
    case Director = 'director';
    case Manager = 'manager';
    case Cashier = 'cashier';
    case Reception = 'reception';
    case Coach = 'coach';

    public function isOrganizationWide(): bool
    {
        return $this === self::Owner || $this === self::Director;
    }

    /**
     * Permissions par défaut. La matrice modifiable par le propriétaire viendra avec l'écran
     * des rôles ; elle partira de ces valeurs.
     *
     * @return list<Permission>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Director => array_values(array_filter(
                Permission::cases(),
                fn (Permission $p): bool => $p !== Permission::OrganizationManageLicence,
            )),
            self::Manager => [
                Permission::OrganizationViewBranch,
                Permission::OrganizationManageBranchSettings,
                Permission::IdentityViewStaff,
                Permission::IdentityManageBranchStaff,
                Permission::NotificationsManageBranchRules,
                Permission::CatalogView,
                Permission::SiteViewOrders,
                Permission::ClientsView,
                Permission::ClientsManage,
                Permission::ClientsMerge,
                Permission::ClientsCoachNotes,
                Permission::EntitlementsView,
                Permission::EntitlementsGift,
                Permission::EntitlementsBlock,
                Permission::EntitlementsPause,
                Permission::EntitlementsEnter,
                Permission::EntitlementsUndoEntry,
                Permission::EntitlementsPauseException,
                Permission::EntitlementsFollowUp,
                Permission::EntitlementsReport,
                Permission::SalesView,
                Permission::SalesSell,
                Permission::SalesDiscount,
                Permission::SalesRefund,
                Permission::SalesChangePlan,
                Permission::SalesCashOut,
                Permission::InventoryView,
                Permission::InventoryReceive,
                Permission::InventoryCount,
                Permission::FinanceView,
                Permission::FinanceMove,
                Permission::FinanceSpend,
                Permission::FinanceApprove,
                Permission::AccessView,
                Permission::AccessLetIn,
            ],
            self::Cashier, self::Reception => [
                Permission::OrganizationViewBranch,
                Permission::SiteViewOrders,
                Permission::ClientsView,
                Permission::ClientsManage,
                Permission::EntitlementsView,
                Permission::EntitlementsPause,
                Permission::EntitlementsEnter,
                Permission::EntitlementsFollowUp,
                Permission::SalesView,
                Permission::SalesSell,
                Permission::AccessView,
            ],
            self::Coach => [
                Permission::OrganizationViewBranch,
                Permission::ClientsView,
                Permission::ClientsCoachNotes,
                Permission::EntitlementsView,
            ],
        };
    }
}
