<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Support;

use App\Modules\Entitlements\Actions\AlertBlockedAtDesk;
use App\Support\Clients\AccessAlerts;

/**
 * Le scan de l'accueil prévient le gérant par ce contrat.
 */
final readonly class EntitlementAccessAlerts implements AccessAlerts
{
    public function __construct(private AlertBlockedAtDesk $alert) {}

    public function blockedAtDesk(int $personId, int $branchId, ?int $by): void
    {
        $this->alert->handle($personId, $branchId, $by);
    }
}
