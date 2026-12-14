<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Un module qui peut empêcher, pour l'instant, d'effacer les données d'un client (abonnement en
 * cours, reste à payer…).
 */
interface ErasureCheck
{
    /**
     * Les raisons, prêtes à lire, qui empêchent l'effacement ; vide si rien ne s'y oppose.
     *
     * @return list<string>
     */
    public function blockers(int $personId): array;
}
