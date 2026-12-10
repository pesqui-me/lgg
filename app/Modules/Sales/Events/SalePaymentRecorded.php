<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un encaissement ou un remboursement vient d'être ajouté à une vente.
 * La trésorerie (phase 5) s'y abonnera.
 */
final readonly class SalePaymentRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $saleId,
        public int $branchId,
    ) {}
}
