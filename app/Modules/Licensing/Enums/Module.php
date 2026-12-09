<?php

declare(strict_types=1);

namespace App\Modules\Licensing\Enums;

/**
 * Modules de NOGYM. Le cœur est toujours actif ; les options dépendent de la licence.
 */
enum Module: string
{
    // Cœur
    case Organization = 'organization';
    case Identity = 'identity';
    case Catalog = 'catalog';
    case Clients = 'clients';
    case Entitlements = 'entitlements';
    case Sales = 'sales';
    case Payments = 'payments';
    case Finance = 'finance';
    case Access = 'access';
    case Notifications = 'notifications';
    case Site = 'site';
    case Portal = 'portal';
    case Reporting = 'reporting';

    // Options
    case OnlinePayments = 'online_payments';
    case Referral = 'referral';
    case Shop = 'shop';
    case Commissions = 'commissions';
    case Invoicing = 'invoicing';
    case Campaigns = 'campaigns';
    case Messaging = 'messaging';
    case Biometrics = 'biometrics';
    case ClassBooking = 'class_booking';

    public function isCore(): bool
    {
        return match ($this) {
            self::Organization, self::Identity, self::Catalog, self::Clients, self::Entitlements,
            self::Sales, self::Payments, self::Finance, self::Access, self::Notifications,
            self::Site, self::Portal, self::Reporting => true,
            default => false,
        };
    }
}
