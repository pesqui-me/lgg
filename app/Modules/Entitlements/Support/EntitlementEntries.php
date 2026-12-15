<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Support;

use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Actions\RecordEntry;
use App\Modules\Entitlements\Actions\ResumeEntitlement;
use App\Modules\Entitlements\Actions\UndoEntry;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\ClientEntry;
use App\Support\Clients\EntrySource;
use Illuminate\Support\Facades\DB;

/**
 * Les entrées en salle pour l'accueil (scan, fiche), sans exposer les tables des droits.
 */
final readonly class EntitlementEntries implements ClientEntries
{
    public function __construct(
        private RecordEntry $record,
        private UndoEntry $undo,
        private ResumeEntitlement $resume,
        private BranchToday $today,
    ) {}

    public function enter(int $personId, int $branchId, EntrySource $source, ?int $by = null, bool $resume = false): ClientEntry
    {
        $entry = DB::transaction(function () use ($personId, $branchId, $source, $by, $resume): EntitlementEntry {
            if ($resume) {
                // « Reprendre aujourd'hui et entrer » : seuls les jours vraiment en pause comptent.
                $today = $this->today->handle($branchId);
                $paused = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')
                    ->where('person_id', $personId)
                    ->whereNull('cancelled_at')
                    ->where(fn ($q) => $q->where('branch_id', $branchId)->orWhere('all_branches', true))
                    ->get()
                    ->first(fn (Entitlement $e): bool => $e->statusOn($today) === EntitlementStatus::Paused);
                if ($paused !== null) {
                    $this->resume->handle($paused, $by);
                }
            }

            return $this->record->handle($personId, $branchId, $source, $by);
        });

        return self::present($entry, ! $entry->wasRecentlyCreated);
    }

    public function find(string $entryId): ?ClientEntry
    {
        $entry = EntitlementEntry::query()->withoutGlobalScope('branch')->where('public_id', $entryId)->first();

        return $entry === null ? null : self::present($entry);
    }

    public function undo(string $entryId, ?int $by = null, ?string $reason = null): ClientEntry
    {
        // Avec la portée de succursale : une entrée d'une autre succursale ne s'annule pas d'ici.
        $entry = EntitlementEntry::query()->where('public_id', $entryId)->first();
        if ($entry === null) {
            throw EntitlementRefused::because('entry_unknown');
        }

        return self::present($this->undo->handle($entry, $by, $reason));
    }

    /** L'entrée vue par l'accueil : la séance comptée (« 4 sur 10 ») et ce qui reste. */
    public static function present(EntitlementEntry $entry, bool $repeat = false): ClientEntry
    {
        // La fin du droit dépend de ses pauses : chargées ici si l'appelant ne l'a pas fait.
        $entry->loadMissing('entitlement.pauses');
        $right = $entry->entitlement;
        $session = null;
        if ($entry->counted && ! $entry->isUndone()) {
            $session = EntitlementEntry::query()->withoutGlobalScope('branch')
                ->where('entitlement_id', $right->id)
                ->where('counted', true)
                ->whereNull('undone_at')
                ->where(fn ($q) => $q->where('entered_at', '<', $entry->entered_at)
                    ->orWhere(fn ($q) => $q->where('entered_at', $entry->entered_at)->where('id', '<=', $entry->id)))
                ->count();
        }

        return new ClientEntry(
            $entry->public_id,
            $entry->person_id,
            $right->offer_name,
            $entry->entered_at,
            $entry->undoUntil(),
            $entry->counted,
            $session,
            $entry->counted ? $right->sessionsBought() : null,
            $entry->counted ? $right->sessionsLeft() : null,
            $right->endsOn(),
            $entry->undone_at,
            $repeat,
        );
    }
}
