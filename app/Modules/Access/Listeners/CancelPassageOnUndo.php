<?php

declare(strict_types=1);

namespace App\Modules\Access\Listeners;

use App\Modules\Access\Actions\CancelEntrance;
use App\Modules\Entitlements\Events\EntryUndone;

/**
 * Une entrée annulée côté droits : le client n'est plus compté en salle.
 */
final readonly class CancelPassageOnUndo
{
    public function __construct(private CancelEntrance $cancel) {}

    public function handle(EntryUndone $event): void
    {
        $this->cancel->handle($event->entryId, $event->by);
    }
}
