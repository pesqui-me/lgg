<?php

declare(strict_types=1);

namespace App\Modules\Finance\Data;

use App\Modules\Finance\Enums\ApprovalLevel;

/** Ce que les règles d'accord disent d'une dépense, avant de savoir qui la saisit. */
final readonly class ApprovalDecision
{
    public function __construct(
        /** null : rien à accorder. */
        public ?ApprovalLevel $level,
        /** Demander avant de payer (sinon : payer puis faire valider). */
        public bool $before,
        /** Pourquoi : off, free, category_free, below, manager, direction, category_direction. */
        public string $reason,
        /** Les bornes des paliers, en unités de la monnaie, pour l'expliquer. */
        public int $free = 0,
        public int $manager = 0,
    ) {}

    /** Celui qui saisit peut-il l'accorder lui-même (le gérant au palier du gérant, la direction partout) ? */
    public function selfApproved(bool $manager, bool $direction): bool
    {
        return $this->level === null
            || $direction
            || ($this->level === ApprovalLevel::Manager && $manager);
    }

    /** Ce qu'il faut faire, pour celui qui saisit : free (rien), after (payer puis faire valider), before (demander). */
    public function step(bool $manager, bool $direction): string
    {
        if ($this->selfApproved($manager, $direction)) {
            return 'free';
        }

        return $this->before ? 'before' : 'after';
    }
}
