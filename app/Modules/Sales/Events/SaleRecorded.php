<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une vente vient d'être enregistrée (avec ses premiers encaissements).
 * La trésorerie (phase 5) s'y abonnera.
 */
final readonly class SaleRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $saleId,
        public int $branchId,
    ) {}
}
