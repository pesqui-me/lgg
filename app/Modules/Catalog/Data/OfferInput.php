<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;

/**
 * Ce qu'on saisit pour créer ou modifier une offre. Les textes sont par langue.
 */
final readonly class OfferInput
{
    /**
     * @param  array<string, string>  $name  langue => nom
     * @param  array<string, string>  $description  langue => description
     */
    public function __construct(
        public string $code,
        public array $name,
        public OfferKind $kind,
        public ?int $durationValue = null,
        public ?DurationUnit $durationUnit = null,
        public ?int $sessions = null,
        public array $description = [],
        public bool $allBranchesAccess = false,
        public bool $isPublic = true,
        public int $sortOrder = 0,
    ) {}
}
