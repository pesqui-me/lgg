<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Http\Middleware\SetBranchContext;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use App\Modules\Organization\Contracts\Branches;

/**
 * Change la succursale courante de la session (null = toutes les succursales).
 *
 * Refuse en silence une succursale que la personne ne voit pas, et la vue de toutes les
 * succursales à qui n'a pas de rôle d'organisation. Renvoie si le changement a eu lieu.
 */
final readonly class SwitchBranch
{
    public function __construct(
        private StaffAccess $access,
        private Branches $branches,
    ) {}

    public function handle(Staff $staff, ?int $branchId): bool
    {
        $visible = $this->access->branchIds($staff);

        if ($visible === [] || ($branchId === null && $visible !== null)) {
            return false;
        }

        if ($branchId !== null && ($visible === null ? ! $this->branches->exists($branchId) : ! in_array($branchId, $visible, true))) {
            return false;
        }

        session()->put(SetBranchContext::SESSION_KEY, $branchId ?? SetBranchContext::ALL);

        return true;
    }
}
