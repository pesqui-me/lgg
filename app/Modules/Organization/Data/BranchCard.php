<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

/**
 * Ce qu'on peut montrer d'une succursale au public (site, reçus).
 */
final readonly class BranchCard
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public ?string $city,
        public ?string $address,
        public ?string $phone,
        public string $timezone,
    ) {}
}
