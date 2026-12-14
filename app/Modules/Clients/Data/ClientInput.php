<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

use App\Modules\Clients\Enums\ClientSource;
use App\Modules\Clients\Enums\Gender;
use Carbon\CarbonImmutable;

/**
 * Ce qu'on saisit sur une fiche client. Seuls le nom et un contact sont obligatoires ;
 * le reste se complète « plus tard », quand le client a le temps.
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
        public ?string $emergencyName = null,
        public ?string $emergencyPhone = null,
        public ?int $referrerId = null,
        public ?ClientSource $source = null,
    ) {}
}
