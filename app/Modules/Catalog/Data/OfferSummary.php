<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Support\Money\Money;

/**
 * Une offre en vente dans une succursale, telle que les autres modules la voient.
 */
final readonly class OfferSummary
{
    public function __construct(
        public string $publicId,
        public string $code,
        public string $name,
        public string $description,
        public OfferKind $kind,
        public ?int $durationValue,
        public ?DurationUnit $durationUnit,
        public ?int $sessions,
        public bool $allBranchesAccess,
        public int $branchId,
        public Money $price,
    ) {}
}
