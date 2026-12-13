<?php

declare(strict_types=1);

namespace App\Modules\Identity\Data;

use App\Modules\Identity\Models\Station;

/**
 * Poste tout juste déclaré, avec le jeton à poser dans le cookie de l'appareil (une seule fois).
 */
final readonly class DeclaredStation
{
    public function __construct(
        public Station $station,
        public string $token,
    ) {}
}
