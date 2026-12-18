<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Un client vient d'entrer (scan ou bouton « Entrée » de sa fiche). Une carte relue dans les
 * 15 minutes n'émet rien : c'est la même entrée. Le module Accès en tient le journal des passages.
 */
final readonly class ClientEntered implements ShouldDispatchAfterCommit
{
    public function __construct(
        /** Identifiant public de l'entrée. */
        public string $entryId,
        public int $personId,
        public int $branchId,
        /** scan ou desk */
        public string $source,
        public CarbonImmutable $enteredAt,
        public ?int $by = null,
    ) {}
}
