<?php

declare(strict_types=1);

namespace App\Modules\Organization\Contracts;

/**
 * Ce que les autres modules ont le droit de savoir des succursales.
 */
interface Branches
{
    /** La succursale existe et n'est pas archivée. */
    public function exists(int $branchId): bool;

    /**
     * Identifiants des succursales actives.
     *
     * @return list<int>
     */
    public function activeIds(): array;

    /** Fuseau IANA de la succursale (null si elle n'existe pas). */
    public function timezone(int $branchId): ?string;

    /**
     * Noms des succursales actives, par id ; $ids null = toutes.
     *
     * @param  list<int>|null  $ids
     * @return array<int, string>
     */
    public function names(?array $ids = null): array;
}
