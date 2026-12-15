<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Listeners;

use App\Modules\Catalog\Actions\LockOfferCode;
use App\Modules\Entitlements\Events\EntitlementGranted;

final readonly class LockCodeOnFirstSale
{
    public function __construct(private LockOfferCode $lock) {}

    public function handle(EntitlementGranted $event): void
    {
        $this->lock->handle($event->offerPublicId);
    }
}
