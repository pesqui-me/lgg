<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Organization\Contracts\Settings;

/**
 * Qui doit confirmer sa connexion par un code e-mail : la direction et les gérants, tant que
 * le réglage identity.login_code est actif (comme nogymv2).
 */
final readonly class LoginPolicy
{
    public function __construct(private Settings $settings, private StaffAccess $access) {}

    public function needsCode(Staff $staff): bool
    {
        if ($this->settings->get('identity.login_code') !== true) {
            return false;
        }

        foreach ([Role::Owner, Role::Director, Role::Manager] as $role) {
            if ($this->access->hasRole($staff, $role)) {
                return true;
            }
        }

        return false;
    }
}
