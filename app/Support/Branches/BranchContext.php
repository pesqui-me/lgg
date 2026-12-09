<?php

declare(strict_types=1);

namespace App\Support\Branches;

/**
 * Succursale courante de la requête (choisie à la connexion pour le personnel).
 *
 * Null = aucune restriction : console, tâches planifiées, vue consolidée explicite.
 */
final class BranchContext
{
    private ?int $branchId = null;

    public function set(?int $branchId): void
    {
        $this->branchId = $branchId;
    }

    public function id(): ?int
    {
        return $this->branchId;
    }

    public function isSet(): bool
    {
        return $this->branchId !== null;
    }

    /**
     * Exécute $callback sans restriction de succursale (vue consolidée), puis rétablit le contexte.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function consolidated(callable $callback): mixed
    {
        $previous = $this->branchId;
        $this->branchId = null;

        try {
            return $callback();
        } finally {
            $this->branchId = $previous;
        }
    }
}
