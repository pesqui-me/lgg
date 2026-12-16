<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un règlement d'ardoise vient d'être encaissé : le reçu part par e-mail au client.
 */
final readonly class TabPaid implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $tabId,
        public int $tabPaymentId,
        public int $branchId,
    ) {}
}
