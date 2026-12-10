<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

/**
 * Permissions au format module.action. Chaque module ajoute les siennes au fil des phases.
 */
enum Permission: string
{
    case OrganizationViewBranch = 'organization.view_branch';
    case OrganizationManageBranches = 'organization.manage_branches';
    case OrganizationManageSettings = 'organization.manage_settings';
    case OrganizationManageBranchSettings = 'organization.manage_branch_settings';
    case OrganizationManageLicence = 'organization.manage_licence';
    case IdentityViewStaff = 'identity.view_staff';
    case IdentityManageStaff = 'identity.manage_staff';
    case IdentityManageBranchStaff = 'identity.manage_branch_staff';
    case NotificationsManageRules = 'notifications.manage_rules';
    case NotificationsManageBranchRules = 'notifications.manage_branch_rules';
    case CatalogManageOffers = 'catalog.manage_offers';
    case CatalogManageBranchPrices = 'catalog.manage_branch_prices';
    case PaymentsManageProviders = 'payments.manage_providers';
    case SiteManage = 'site.manage';
    case SiteViewOrders = 'site.view_orders';
    case ClientsView = 'clients.view';
    case ClientsManage = 'clients.manage';
    case ClientsMerge = 'clients.merge';
    case EntitlementsView = 'entitlements.view';
    case EntitlementsGrant = 'entitlements.grant';
    case EntitlementsPause = 'entitlements.pause';
    case EntitlementsCancel = 'entitlements.cancel';
    case SalesView = 'sales.view';
    case SalesSell = 'sales.sell';
    case SalesDiscount = 'sales.discount';
    case SalesRefund = 'sales.refund';
}
