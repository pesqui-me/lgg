<?php

declare(strict_types=1);

namespace App\Modules\Identity\Data;

/**
 * Une personne affichée à l'écran verrouillé du poste.
 */
final readonly class StationMember
{
    public function __construct(
        public int $id,
        public string $name,
        public string $shortName,
        public string $firstName,
        public string $initials,
        public string $role,
        public bool $isLast,
        public bool $locked,
    ) {}
}
