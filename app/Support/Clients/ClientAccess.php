<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Le droit d'accès de clients, fourni par le module des droits d'accès et lu par l'accueil (scan,
 * barre de commande) sans connaître ses tables.
 */
interface ClientAccess
{
    /**
     * @param  list<int>  $personIds
     * @param  int|null  $branchId  succursale regardée (null = toutes)
     * @return array<int, AccessCheck> par identifiant de personne ; absent = aucun abonnement
     */
    public function for(array $personIds, ?int $branchId): array;
}
