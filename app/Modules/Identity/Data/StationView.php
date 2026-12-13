<?php

declare(strict_types=1);

namespace App\Modules\Identity\Data;

/**
 * Le poste d'accueil sur lequel la session courante est ouverte (pour la coquille).
 */
final readonly class StationView
{
    public function __construct(
        public int $id,
        public string $name,
        public int $lockSeconds,
    ) {}
}
