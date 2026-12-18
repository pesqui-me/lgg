<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\Room;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Le client sort : au 2e passage de sa carte, ou avec « Sortie » dans la liste « En salle ».
 * La sortie termine son entrée en cours ; il quitte aussitôt la liste.
 */
final readonly class RecordExit
{
    public function __construct(private Room $room) {}

    public function handle(int $personId, int $branchId, EntrySource $source, ?int $by = null): Passage
    {
        return DB::transaction(function () use ($personId, $branchId, $source, $by): Passage {
            $entrance = $this->room->entranceOf($personId, $branchId);
            if ($entrance === null) {
                throw AccessRefused::because('not_inside');
            }
            // Verrou : deux postes qui notent la même sortie au même moment n'en font qu'une.
            Passage::query()->withoutGlobalScope('branch')->whereKey($entrance->id)->lockForUpdate()->first();
            if ($entrance->exits()->whereNull('cancelled_at')->exists()) {
                throw AccessRefused::because('not_inside');
            }

            return Passage::query()->withoutGlobalScope('branch')->create([
                'branch_id' => $branchId,
                'person_id' => $personId,
                'kind' => PassageKind::Out,
                'in_id' => $entrance->id,
                'source' => $source,
                'created_by' => $by,
                'happened_at' => CarbonImmutable::now(),
            ]);
        });
    }
}
