<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Events\EntryUndone;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\EntitlementEntry;
use Carbon\CarbonImmutable;

/**
 * Une entrée comptée par erreur (carte lue deux fois, mauvais client) est annulée : la séance du
 * carnet est rendue. Pendant 15 minutes l'accueil le fait seul ; après, un motif est demandé
 * (et l'écran réserve le geste au gérant). Rien n'est effacé : l'entrée garde qui l'a annulée,
 * quand et pourquoi.
 */
final readonly class UndoEntry
{
    public function handle(EntitlementEntry $entry, ?int $by = null, ?string $reason = null): EntitlementEntry
    {
        if ($entry->isUndone()) {
            throw EntitlementRefused::because('entry_already_undone');
        }

        $reason = $reason === null ? '' : trim($reason);
        if (CarbonImmutable::now()->gt($entry->undoUntil()) && mb_strlen($reason) < 3) {
            throw EntitlementRefused::because('entry_undo_reason');
        }

        $entry->forceFill([
            'undone_at' => CarbonImmutable::now(),
            'undone_by' => $by,
            'undo_reason' => $reason === '' ? null : mb_substr($reason, 0, 300),
        ])->save();
        event(new EntryUndone($entry->public_id, $entry->person_id, $entry->branch_id, $by));

        return $entry;
    }
}
