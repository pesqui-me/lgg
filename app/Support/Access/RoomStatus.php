<?php

declare(strict_types=1);

namespace App\Support\Access;

/**
 * Ce qu'une salle montre au public à un instant : ouverte ou non, jusqu'à quand, et quand elle
 * rouvre. Heures « HH:MM » dans le fuseau de la salle ; $opensIn = 0 aujourd'hui, 1 demain…
 */
final readonly class RoomStatus
{
    public function __construct(
        public bool $open,
        public ?string $closesAt = null,
        public ?string $opensAt = null,
        public ?int $opensIn = null,
        public ?int $opensDay = null,
    ) {}
}
