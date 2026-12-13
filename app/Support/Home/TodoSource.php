<?php

declare(strict_types=1);

namespace App\Support\Home;

/**
 * Un module qui signale ce qui attend l'équipe aujourd'hui.
 */
interface TodoSource
{
    /**
     * Seules les choses à faire (compte supérieur à zéro) sont rendues.
     *
     * @return list<Todo>
     */
    public function todos(int $branchId): array;
}
