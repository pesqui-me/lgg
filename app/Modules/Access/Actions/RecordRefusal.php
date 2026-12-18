<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Models\Passage;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;

/**
 * Un scan qui n'a pas laissé entrer rejoint le journal : client refusé (avec son motif) ou carte
 * inconnue. La même carte refusée pour le même motif dans la minute n'est notée qu'une fois (la
 * douchette relit souvent deux fois).
 */
final readonly class RecordRefusal
{
    /** Relectures ignorées pendant ce délai, en secondes. */
    public const int SAME_SECONDS = 60;

    public function handle(?int $personId, string $code, int $branchId, string $reason, EntrySource $source, ?int $by = null): ?Passage
    {
        $kind = $personId === null ? PassageKind::Unknown : PassageKind::Refused;
        $code = mb_substr(trim($code), 0, 64);
        $reason = mb_substr($reason, 0, 40);
        $now = CarbonImmutable::now();

        $same = Passage::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->where('kind', $kind->value)
            ->where('happened_at', '>=', $now->subSeconds(self::SAME_SECONDS))
            ->when($personId === null, fn ($q) => $q->whereNull('person_id')->where('code', $code), fn ($q) => $q->where('person_id', $personId))
            ->where('reason', $reason)
            ->exists();
        if ($same) {
            return null;
        }

        return Passage::query()->withoutGlobalScope('branch')->create([
            'branch_id' => $branchId,
            'person_id' => $personId,
            'kind' => $kind,
            'code' => $code === '' ? null : $code,
            'reason' => $reason,
            'source' => $source,
            'created_by' => $by,
            'happened_at' => $now,
        ]);
    }
}
