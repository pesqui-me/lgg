<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Ce qui ouvre droit à un tarif réservé (convention, pièce justificative à jour), fourni par le
 * module des clients et lu par le catalogue sans connaître ses tables.
 */
interface ClientEligibility
{
    public function of(int $personId): Eligibility;

    /**
     * Les conventions en cours, pour réserver un tarif ou une offre à leurs membres.
     *
     * @return array<int, array{name: string, badge: string, members: int}>
     */
    public function conventions(): array;

    /**
     * Les pièces qui peuvent justifier un tarif (« carte étudiant »), par leur clé.
     *
     * @return array<string, string>
     */
    public function proofKinds(): array;
}
