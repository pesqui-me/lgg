<?php

declare(strict_types=1);

namespace App\Support\Access;

use Carbon\CarbonImmutable;

/**
 * Un invité entré avec un membre, tel que l'accueil le voit : qui, le combientième du mois.
 */
final readonly class PassageGuest
{
    public function __construct(
        /** Identifiant public de la venue. */
        public string $id,
        public int $memberId,
        public int $guestId,
        public string $guestName,
        public int $number,
        public int $allowed,
        public CarbonImmutable $at,
        public ?CarbonImmutable $cancelledAt = null,
    ) {}

    public function undoUntil(): CarbonImmutable
    {
        return $this->at->addMinutes(15);
    }

    public function undoable(?CarbonImmutable $now = null): bool
    {
        return $this->cancelledAt === null && ($now ?? CarbonImmutable::now())->lte($this->undoUntil());
    }
}
