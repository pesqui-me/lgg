<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Une entrée a été annulée (mauvais client, carte lue par erreur) : le client n'est plus compté
 * en salle.
 */
final readonly class EntryUndone implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $entryId,
        public int $personId,
        public int $branchId,
        public ?int $by = null,
    ) {}
}
