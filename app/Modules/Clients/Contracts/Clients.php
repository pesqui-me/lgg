<?php

declare(strict_types=1);

namespace App\Modules\Clients\Contracts;

use App\Modules\Clients\Data\ClientCard;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Exceptions\ClientRefused;

/**
 * Accès des autres modules aux clients.
 */
interface Clients
{
    /** Par code client ou identifiant public ; un doublon fusionné renvoie la fiche gardée. */
    public function find(string $codeOrPublicId): ?ClientCard;

    public function findById(int $id): ?ClientCard;

    /**
     * Fiches qui ressemblent à ce contact (même téléphone ou même e-mail), pour éviter un doublon.
     *
     * @return list<ClientCard>
     */
    public function lookalikes(?string $phone, ?string $email): array;

    /**
     * Crée une fiche après que la personne a vérifié les ressemblances (lookalikes).
     *
     * @throws ClientRefused
     */
    public function register(ClientInput $input, ?int $by = null): ClientCard;

    /**
     * @return list<ClientCard>
     */
    public function search(string $term, int $limit = 10): array;
}
