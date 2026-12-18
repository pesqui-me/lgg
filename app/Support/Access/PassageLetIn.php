<?php

declare(strict_types=1);

namespace App\Support\Access;

use Carbon\CarbonImmutable;

/**
 * Un client laissé entrer sans droit d'accès, tel que l'accueil le voit.
 */
final readonly class PassageLetIn
{
    public function __construct(
        /** Identifiant public du passage. */
        public string $id,
        public int $personId,
        public CarbonImmutable $at,
        public LetInMotive $motive,
        public ?string $note = null,
        public ?CarbonImmutable $cancelledAt = null,
    ) {}

    /** L'accueil peut l'annuler seul pendant 15 minutes. */
    public function undoUntil(): CarbonImmutable
    {
        return $this->at->addMinutes(15);
    }

    public function undoable(?CarbonImmutable $now = null): bool
    {
        return $this->cancelledAt === null && ($now ?? CarbonImmutable::now())->lte($this->undoUntil());
    }
}
