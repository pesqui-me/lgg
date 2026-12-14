<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

/** Le badge d'une convention, tel que les autres modules l'affichent (scan, caisse, carte). */
final readonly class ConventionBadge
{
    public function __construct(
        public string $name,
        public string $badge,
        public string $color,
    ) {}
}
