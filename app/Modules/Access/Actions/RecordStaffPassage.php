<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Models\StaffPassage;
use App\Modules\Access\Queries\Room;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Support\Access\PassageStaff;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;

/**
 * Un badge d'équipe passé au scan (accueil ou borne) : la première fois du jour, c'est l'arrivée ;
 * la suivante, le départ ; et ainsi de suite. Relu dans la minute, rien de plus n'est noté.
 */
final readonly class RecordStaffPassage
{
    /** Une douchette relit souvent deux fois : ignoré pendant ce délai. */
    public const int REPEAT_SECONDS = 60;

    public function __construct(private Room $room, private StaffDirectory $staff) {}

    public function handle(int $staffId, int $branchId, EntrySource $source, ?int $by = null, ?int $pointId = null): PassageStaff
    {
        $now = CarbonImmutable::now();
        [$from] = $this->room->day($branchId, $now);
        $last = StaffPassage::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->where('staff_id', $staffId)
            ->where('happened_at', '>=', $from)
            ->orderByDesc('happened_at')->orderByDesc('id')
            ->first();
        $name = $this->staff->names([$staffId])[$staffId] ?? '';

        if ($last !== null && $last->happened_at->diffInSeconds($now) < self::REPEAT_SECONDS) {
            return new PassageStaff($name, $last->kind === PassageKind::In, $last->happened_at, repeat: true);
        }

        $arriving = $last === null || $last->kind === PassageKind::Out;
        StaffPassage::query()->withoutGlobalScope('branch')->create([
            'branch_id' => $branchId,
            'staff_id' => $staffId,
            'kind' => $arriving ? PassageKind::In : PassageKind::Out,
            'source' => $source,
            'point_id' => $pointId,
            'created_by' => $by,
            'happened_at' => $now,
        ]);

        return new PassageStaff($name, $arriving, $now, $arriving ? null : $last->happened_at);
    }
}
