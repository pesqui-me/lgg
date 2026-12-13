<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Organization\Contracts\Settings;

/**
 * Qui doit confirmer sa connexion par un code e-mail sur un nouvel appareil : toujours le
 * propriétaire et la direction (admins) ; les gérants tant que le réglage
 * identity.manager_login_code est actif (oui par défaut, comme nogymv2).
 */
final readonly class LoginPolicy
{
    public function __construct(private Settings $settings, private StaffAccess $access) {}

    public function needsCode(Staff $staff): bool
    {
        if ($this->access->hasRole($staff, Role::Owner) || $this->access->hasRole($staff, Role::Director)) {
            return true;
        }

        return $this->access->hasRole($staff, Role::Manager)
            && $this->settings->get('identity.manager_login_code') === true;
    }
}
