<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Modules\Identity\Data\StaffContact;
use App\Modules\Identity\Enums\Role;

/**
 * Ce que les autres modules (Notifications…) peuvent lire du personnel.
 */
interface StaffDirectory
{
    /**
     * Membres actifs ayant ce rôle. $branchId null = toutes les succursales ; sinon ceux qui
     * ont ce rôle dans cette succursale ou au niveau de l'organisation.
     *
     * @return list<int>
     */
    public function activeIdsWithRole(Role $role, ?int $branchId): array;

    /** Le membre est actif et peut voir cette succursale (null = organisation). */
    public function canSeeBranch(int $staffId, ?int $branchId): bool;

    public function contact(int $staffId): ?StaffContact;
}
