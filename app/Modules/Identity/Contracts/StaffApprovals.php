<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Modules\Identity\Exceptions\StationRefused;

/**
 * Un geste réservé au gérant, fait à l'accueil : le gérant le confirme sur place avec son code
 * de poste, sans se connecter. Les capacités sont celles de l'autorisation (« sales.change_plan »).
 */
interface StaffApprovals
{
    /**
     * Ceux qui peuvent confirmer ce geste dans cette succursale avec leur code de poste
     * (actifs, rôle qui le permet, code choisi), par nom.
     *
     * @return array<int, string> id => nom
     */
    public function approvers(int $branchId, string $ability): array;

    /**
     * Vérifie le code de poste de ce membre pour ce geste. Cinq codes faux bloquent ses
     * confirmations quelques minutes.
     *
     * @throws StationRefused
     */
    public function approve(int $staffId, string $pin, int $branchId, string $ability): void;

    /** Ce membre peut-il faire ce geste dans cette succursale (par son rôle) ? */
    public function allows(int $staffId, int $branchId, string $ability): bool;
}
