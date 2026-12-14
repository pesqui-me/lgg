<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Un module qui raconte sa part de la vie d'un client (ventes, abonnement, passages…) dans le
 * journal de la fiche, sans que le module Clients connaisse ses tables.
 */
interface JournalSource
{
    /**
     * Les lignes les plus récentes, de la plus récente à la plus ancienne.
     *
     * @return list<JournalEntry>
     */
    public function entries(int $personId, int $limit): array;
}
