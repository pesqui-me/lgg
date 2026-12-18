<?php

declare(strict_types=1);

namespace App\Support\Access;

use Carbon\CarbonImmutable;

/**
 * Une sortie telle que l'accueil la voit : quand le client était entré, combien de temps il est
 * resté, et si la sortie a été annulée.
 */
final readonly class PassageExit
{
    public function __construct(
        /** Identifiant public de la sortie. */
        public string $id,
        public int $personId,
        public CarbonImmutable $enteredAt,
        public CarbonImmutable $leftAt,
        public ?CarbonImmutable $cancelledAt = null,
    ) {}

    /** Le temps passé en salle, en minutes. */
    public function minutes(): int
    {
        return max(0, intdiv($this->leftAt->getTimestamp() - $this->enteredAt->getTimestamp(), 60));
    }
}
