<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une sortie d'argent du tiroir vient d'être notée. La trésorerie la reprend dans les dépenses de la
 * salle (payée avec le tiroir), sans toucher aux comptes : la fermeture de la caisse compte déjà
 * l'argent qui reste.
 */
final readonly class CashOutRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public string $publicId,
        public int $branchId,
        /** La catégorie de NOGYM (transport, upkeep…). */
        public string $category,
        /** Le nom d'une catégorie ajoutée par la direction ; vide pour celles de NOGYM. */
        public string $categoryLabel,
        public string $reason,
        public int $amountMinor,
        public string $currency,
        public bool $hasPhoto,
        public CarbonImmutable $at,
        public ?int $by,
    ) {}
}
