<?php

declare(strict_types=1);

namespace App\Modules\Organization\Contracts;

use App\Modules\Organization\Data\ResolvedSetting;

/**
 * Lecture des réglages en cascade : personne → succursale → organisation → défaut du module.
 * Seul point d'accès des autres modules à leurs réglages.
 */
interface Settings
{
    public function get(string $key, ?int $branchId = null, ?int $personId = null): string|int|bool;

    public function resolve(string $key, ?int $branchId = null, ?int $personId = null): ResolvedSetting;
}
