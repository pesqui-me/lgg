<?php

declare(strict_types=1);

namespace App\Modules\Clients\Contracts;

use App\Modules\Clients\Data\ClientCard;

/**
 * Accès des autres modules aux clients.
 */
interface Clients
{
    /** Par code client ou identifiant public ; un doublon fusionné renvoie la fiche gardée. */
    public function find(string $codeOrPublicId): ?ClientCard;

    public function findById(int $id): ?ClientCard;

    /**
     * @return list<ClientCard>
     */
    public function search(string $term, int $limit = 10): array;
}
