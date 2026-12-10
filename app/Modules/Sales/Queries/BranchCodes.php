<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Data\BranchCard;

/**
 * Codes et coordonnées des succursales, pour numéroter et imprimer les ventes.
 */
final class BranchCodes
{
    /** @var array<int, BranchCard>|null */
    private ?array $cards = null;

    public function __construct(private readonly Branches $branches) {}

    public function card(int $branchId): ?BranchCard
    {
        if ($this->cards === null) {
            $this->cards = [];
            foreach ($this->branches->directory() as $card) {
                $this->cards[$card->id] = $card;
            }
        }

        return $this->cards[$branchId] ?? null;
    }

    public function code(int $branchId): string
    {
        return $this->card($branchId)->code ?? (string) $branchId;
    }
}
