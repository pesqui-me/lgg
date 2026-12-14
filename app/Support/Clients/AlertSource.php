<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Un module qui a quelque chose d'urgent à dire en tête de la fiche client.
 */
interface AlertSource
{
    /**
     * @return list<ClientAlert>
     */
    public function alerts(int $personId): array;
}
