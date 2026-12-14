<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

use Carbon\CarbonImmutable;

/** Une pré-inscription en attente, telle que l'accueil la voit (scan, reprise). */
final readonly class PreRegistrationCard
{
    public function __construct(
        public string $code,
        public string $name,
        public ?string $photoUrl,
        public CarbonImmutable $createdAt,
        public CarbonImmutable $expiresAt,
        public string $resumeUrl,
    ) {}
}
