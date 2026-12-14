<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

use Carbon\CarbonImmutable;

/** Ce que le client a rempli sur son téléphone. */
final readonly class PreRegistrationInput
{
    public function __construct(
        public int $branchId,
        public string $firstName,
        public string $lastName,
        public string $phone,
        public ?CarbonImmutable $birthDate = null,
        public bool $whatsappOffers = false,
    ) {}
}
