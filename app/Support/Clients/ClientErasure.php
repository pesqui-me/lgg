<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Registre des vérifications faites avant d'effacer les données d'un client. Chaque module y
 * inscrit ce qui doit d'abord être réglé chez lui ; le module Clients ne connaît pas leurs tables.
 */
final class ClientErasure
{
    /** @var list<class-string<ErasureCheck>> */
    private array $checks = [];

    /**
     * @param  class-string<ErasureCheck>  $check
     */
    public function add(string $check): void
    {
        $this->checks[] = $check;
    }

    /**
     * Ce qui empêche l'effacement, dans l'ordre d'inscription des modules.
     *
     * @return list<string>
     */
    public function blockers(int $personId): array
    {
        $blockers = [];
        foreach ($this->checks as $class) {
            /** @var ErasureCheck $check */
            $check = app($class);
            array_push($blockers, ...$check->blockers($personId));
        }

        return $blockers;
    }
}
