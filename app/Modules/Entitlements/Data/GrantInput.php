<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

use App\Modules\Entitlements\Enums\EntitlementSource;
use Carbon\CarbonImmutable;

final readonly class GrantInput
{
    public function __construct(
        public int $personId,
        public string $offerPublicId,
        public int $branchId,
        public CarbonImmutable $startsOn,
        public EntitlementSource $source = EntitlementSource::Desk,
        public ?string $sourceRef = null,
    ) {}
}
