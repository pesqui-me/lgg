<?php

declare(strict_types=1);

namespace App\Modules\Shell\Queries;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Contracts\StationMode;
use App\Modules\Identity\Enums\Role;
use App\Support\Branches\BranchContext;
use App\Support\Home\HomeKind;
use Illuminate\Support\Facades\Auth;

/**
 * Quel accueil pour la personne connectée : le poste partagé et l'accueil-caisse voient le
 * comptoir, le gérant sa journée de club, les admins toutes les succursales (ou un club choisi).
 */
final readonly class HomeKindResolver
{
    public function __construct(
        private StaffDirectory $staff,
        private StationMode $station,
        private BranchContext $context,
    ) {}

    public function current(): HomeKind
    {
        $id = Auth::id();
        if (! is_int($id) || $this->station->current() !== null) {
            return HomeKind::Desk;
        }

        $roles = $this->staff->rolesIn($id, $this->context->id());

        foreach ($roles as $role) {
            if ($role->isOrganizationWide()) {
                return $this->context->id() === null ? HomeKind::Owner : HomeKind::Manager;
            }
        }

        return in_array(Role::Manager, $roles, true) ? HomeKind::Manager : HomeKind::Desk;
    }

    /** Un admin qui regarde un club peut revenir à la vue de toutes les succursales. */
    public function canSeeAllBranches(): bool
    {
        $id = Auth::id();
        if (! is_int($id) || $this->station->current() !== null) {
            return false;
        }

        foreach ($this->staff->rolesIn($id, null) as $role) {
            if ($role->isOrganizationWide()) {
                return true;
            }
        }

        return false;
    }
}
