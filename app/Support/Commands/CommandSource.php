<?php

declare(strict_types=1);

namespace App\Support\Commands;

/**
 * Un module qui cherche pour la barre de commande. Il ne rend que ce que la personne connectée
 * peut ouvrir, et reste rapide : il est appelé à chaque frappe.
 */
interface CommandSource
{
    /**
     * @param  int|null  $branchId  succursale regardée (null = toutes)
     * @return list<CommandResult>
     */
    public function search(string $term, ?int $branchId, int $limit): array;
}
