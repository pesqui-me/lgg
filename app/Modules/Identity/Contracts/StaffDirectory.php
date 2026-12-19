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

    /**
     * Le membre actif dont c'est le badge d'équipe (code EQ-… lu au scan), qui peut voir cette
     * succursale ; null sinon.
     */
    public function byBadge(string $scanned, int $branchId): ?int;

    /**
     * Le nom de chaque membre, pour signer une ligne de journal ou un historique.
     *
     * @param  list<int>  $staffIds
     * @return array<int, string>
     */
    public function names(array $staffIds): array;

    /**
     * Rôles du membre qui s'appliquent dans cette succursale (ceux d'organisation compris),
     * du plus large au plus restreint. $branchId null = rôles d'organisation seuls.
     *
     * @return list<Role>
     */
    public function rolesIn(int $staffId, ?int $branchId): array;
}
