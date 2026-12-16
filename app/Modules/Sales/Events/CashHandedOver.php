<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une caisse est fermée et des espèces sont sorties du tiroir pour être remises à quelqu'un (gérant,
 * direction). La trésorerie les met « en main » de cette personne, ou au coffre selon la salle.
 */
final readonly class CashHandedOver implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $closingId,
        public int $branchId,
        /** Qui a reçu l'argent ; à défaut, qui a fermé la caisse. */
        public int $holderId,
        public int $amountMinor,
        public string $currency,
        /** Qui tenait la caisse. */
        public string $cashier,
        public CarbonImmutable $at,
        public int $by,
    ) {}
}
