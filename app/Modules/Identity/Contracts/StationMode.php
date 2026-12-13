<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Modules\Identity\Data\StationView;

/**
 * La session courante est-elle ouverte sur un poste d'accueil partagé ?
 */
interface StationMode
{
    public function current(): ?StationView;
}
