<?php

declare(strict_types=1);

namespace App\Modules\Access\Listeners;

use App\Modules\Access\Actions\RecordEntrance;
use App\Modules\Entitlements\Events\ClientEntered;
use App\Support\Clients\EntrySource;

/**
 * Chaque entrée notée par les droits (scan, bouton « Entrée ») rejoint le journal des passages.
 */
final readonly class RecordPassageOnEntry
{
    public function __construct(private RecordEntrance $record) {}

    public function handle(ClientEntered $event): void
    {
        $this->record->handle($event->entryId, $event->personId, $event->branchId,
            EntrySource::tryFrom($event->source) ?? EntrySource::Desk, $event->enteredAt, $event->by);
    }
}
