<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

/**
 * Données d'une nouvelle succursale, déjà validées par l'écran ou l'API.
 */
final readonly class NewBranch
{
    public function __construct(
        public string $code,
        public string $name,
        public string $timezone,
        public ?string $city = null,
        public ?string $address = null,
        public ?string $phone = null,
    ) {}
}
