<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

use App\Modules\Entitlements\Enums\ReminderKind;
use Carbon\CarbonImmutable;

/** Un moment de relance atteint aujourd'hui par un droit, pas encore traité. */
final readonly class DueReminder
{
    public function __construct(
        public ReminderKind $kind,
        public int $entitlementId,
        public int $personId,
        /** Jour de fin (abonnement), de reprise (pause) ou de début (carnet). */
        public CarbonImmutable $dueOn,
    ) {}

    public function key(): string
    {
        return $this->entitlementId.'|'.$this->kind->value.'|'.$this->dueOn->toDateString();
    }
}
