<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\OpeningHours;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;

/**
 * Une entrée notée par les droits d'accès (scan, bouton « Entrée ») rejoint le journal des
 * passages. Une même entrée n'y est jamais notée deux fois ; une carte qui vient de passer
 * dans une autre salle y est signalée (FlagLentCard).
 */
final readonly class RecordEntrance
{
    public function __construct(private OpeningHours $hours, private FlagLentCard $lent, private CheckRoomFill $fill) {}

    public function handle(string $entryId, int $personId, int $branchId, EntrySource $source, CarbonImmutable $at, ?int $by = null): Passage
    {
        $existing = Passage::query()->withoutGlobalScope('branch')->where('entry_id', $entryId)->first();
        if ($existing !== null) {
            return $existing;
        }

        $passage = Passage::query()->withoutGlobalScope('branch')->create([
            'branch_id' => $branchId,
            'person_id' => $personId,
            'kind' => PassageKind::In,
            'entry_id' => $entryId,
            'source' => $source,
            'created_by' => $by,
            'happened_at' => $at,
            'off_hours' => ! $this->hours->isOpen($branchId, $at),
        ]);
        // La même carte vient de passer dans une autre salle : signalée, jamais bloquée.
        $this->lent->handle($passage);
        // La salle presque pleine : le gérant le sait.
        $this->fill->handle($branchId);

        return $passage;
    }
}
