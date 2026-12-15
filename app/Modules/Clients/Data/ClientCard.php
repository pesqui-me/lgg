<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

use Carbon\CarbonImmutable;

/**
 * Ce que les autres modules voient d'un client.
 */
final readonly class ClientCard
{
    public function __construct(
        public int $id,
        public string $publicId,
        public string $code,
        public string $name,
        public ?string $phone,
        public ?string $email,
        public ?int $homeBranchId,
        public ?CarbonImmutable $since = null,
        public ?string $photoUrl = null,
        public ?ConventionBadge $convention = null,
        public string $firstName = '',
    ) {}
}
