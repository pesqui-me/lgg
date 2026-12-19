<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Qui est dans quel groupe (actifs, expirent bientôt, à relancer, en pause), fourni par le module
 * des droits d'accès et lu par la liste des clients sans connaître ses tables.
 */
interface ClientSegments
{
    /**
     * Les identifiants de personnes de chaque groupe. « Expirent bientôt » va du plus proche au plus
     * lointain, « à relancer » du plus récent au plus ancien ; les autres n'ont pas d'ordre.
     *
     * @param  int|null  $branchId  succursale regardée (null = toutes)
     * @return array<value-of<ClientSegment>, list<int>>
     */
    public function people(?int $branchId): array;

    /**
     * Tous les clients qui ont (ou ont eu) un abonnement ou un carnet, toutes salles : la base des
     * groupes, sans les trier. Le poste hors ligne en tire sa liste du jour.
     *
     * @return list<int>
     */
    public function holders(): array;

    /**
     * « Ne viennent plus » : abonnés en cours dans cette salle, sans venue depuis 10 jours.
     *
     * @return list<int>
     */
    public function absent(int $branchId): array;
}
