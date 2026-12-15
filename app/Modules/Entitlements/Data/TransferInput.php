<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

use App\Modules\Entitlements\Enums\TransferReason;

/** À qui et où va l'abonnement, et pourquoi. La même personne dans une autre salle est permise. */
final readonly class TransferInput
{
    public function __construct(
        public int $toPersonId,
        public int $toBranchId,
        public TransferReason $reason,
        public string $detail = '',
    ) {}
}
