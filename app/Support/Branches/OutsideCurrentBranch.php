<?php

declare(strict_types=1);

namespace App\Support\Branches;

use RuntimeException;

/**
 * Tentative d'écrire une donnée pour une autre succursale que la succursale courante.
 */
final class OutsideCurrentBranch extends RuntimeException
{
    public static function forModel(string $model, int $branchId, int $currentBranchId): self
    {
        return new self(sprintf(
            '%s : succursale %d refusée, la succursale courante est %d.',
            $model,
            $branchId,
            $currentBranchId,
        ));
    }
}
