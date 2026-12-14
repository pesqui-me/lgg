<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Le statut d'accès de clients, fourni par le module des droits d'accès et lu par ceux qui
 * montrent des clients (barre de commande, listes) sans connaître ses tables.
 */
interface ClientStatuses
{
    /**
     * @param  list<int>  $personIds
     * @param  int|null  $branchId  succursale regardée (null = toutes)
     * @return array<int, ClientStatus> par identifiant de personne ; absent = rien à dire
     */
    public function for(array $personIds, ?int $branchId): array;
}
