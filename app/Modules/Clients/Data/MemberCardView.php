<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

use App\Modules\Clients\Enums\CardMethod;
use Carbon\CarbonImmutable;

/**
 * Tout ce qu'il faut pour dessiner la carte de membre d'un client (recto, verso, téléphone) et
 * pour la lui envoyer.
 */
final readonly class MemberCardView
{
    public function __construct(
        public int $personId,
        public string $publicId,
        public string $firstName,
        public string $name,
        public string $code,
        public string $since,
        public ?string $photoUrl,
        public string $band,
        public string $bandInk,
        public string $stripe,
        public ?string $convention,
        public string $barcodePath,
        public int $barcodeModules,
        public ?string $phoneUrl,
        public ?string $whatsapp,
        public ?CardMethod $lastMethod = null,
        public ?CarbonImmutable $lastAt = null,
    ) {}

    public function hasPhoto(): bool
    {
        return $this->photoUrl !== null;
    }
}
