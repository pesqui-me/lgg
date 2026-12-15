<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Journal;

use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Clients\JournalEntry;
use App\Support\Clients\JournalSource;
use App\Support\I18n\Translate;

/**
 * Les venues dans le journal de la fiche : chaque entrée (au scan ou avec « Entrée »), la séance
 * comptée pour un carnet, et la séance rendue quand une entrée est annulée.
 */
final readonly class EntryJournal implements JournalSource
{
    public function __construct(private Branches $branches) {}

    public function entries(int $personId, int $limit): array
    {
        $entries = EntitlementEntry::query()->withoutGlobalScope('branch')
            ->with('entitlement')
            ->where('person_id', $personId)
            ->orderByDesc('entered_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
        $names = $this->branches->names(array_values(array_unique($entries->map(fn (EntitlementEntry $e): int => $e->branch_id)->all())));
        $t = fn (string $key, array $replace = []): string => Translate::text('entitlements::entitlements.entries.journal.'.$key, $replace);

        $rows = [];
        foreach ($entries as $entry) {
            $branch = $names[$entry->branch_id] ?? '';
            $how = $t($entry->source->value);
            $rows[] = new JournalEntry(
                $entry->entered_at,
                'visits',
                'log-in',
                $entry->counted ? $t('session', ['branch' => $branch, 'offer' => $entry->entitlement->offer_name]) : $t('entered', ['branch' => $branch]),
                $entry->created_by,
                detail: $how,
            );
            if ($entry->undone_at !== null) {
                $rows[] = new JournalEntry(
                    $entry->undone_at,
                    'visits',
                    'undo-2',
                    $t($entry->counted ? 'undone_session' : 'undone', ['time' => $entry->entered_at->setTimezone((string) ($this->branches->timezone($entry->branch_id) ?? config('app.timezone')))->format('H:i')]),
                    $entry->undone_by,
                    detail: $entry->undo_reason,
                );
            }
        }

        return $rows;
    }
}
