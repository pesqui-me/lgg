<?php

declare(strict_types=1);

namespace App\Support\Access;

use Carbon\CarbonImmutable;

/** L'entrée que la même carte a faite juste avant dans une autre salle : carte prêtée ? */
final readonly class PassageLent
{
    public function __construct(
        public string $branchName,
        public CarbonImmutable $at,
        public int $minutes,
    ) {}
}
