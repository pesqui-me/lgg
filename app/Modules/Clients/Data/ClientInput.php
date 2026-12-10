<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

use App\Modules\Clients\Enums\Gender;
use Carbon\CarbonImmutable;

/**
 * Ce qu'on saisit sur une fiche client.
 */
final readonly class ClientInput
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public ?string $phone = null,
        public ?string $email = null,
        public ?CarbonImmutable $birthDate = null,
        public ?Gender $gender = null,
        public ?int $homeBranchId = null,
        public ?string $notes = null,
    ) {}
}
