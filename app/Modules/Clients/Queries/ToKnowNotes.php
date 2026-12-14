<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Enums\NoteAudience;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Les notes « à savoir » d'un client pour la personne connectée : épinglées, et rappels arrivés à
 * leur date dans le fuseau de la succursale, parmi les notes qu'elle a le droit de lire. Les
 * mêmes en tête de fiche, au scan et à la caisse.
 */
final readonly class ToKnowNotes
{
    public function __construct(
        private BranchContext $context,
        private Branches $branches,
    ) {}

    /**
     * Épinglées d'abord (les plus récentes en tête), puis les rappels du plus ancien au plus récent.
     *
     * @return Collection<int, ClientNote>
     */
    public function for(int $personId): Collection
    {
        $today = $this->today();

        return ClientNote::query()
            ->where('person_id', $personId)
            ->visibleTo(NoteAudience::readable(), $this->actorId())
            ->toKnow($today)
            ->get()
            ->sort(fn (ClientNote $a, ClientNote $b): int => match (true) {
                $a->isPinned() && $b->isPinned() => $b->pinned_at <=> $a->pinned_at,
                $a->isPinned() => -1,
                $b->isPinned() => 1,
                default => $a->remind_on <=> $b->remind_on,
            })
            ->values();
    }

    /** Aujourd'hui dans le fuseau de la succursale regardée. */
    public function today(): CarbonImmutable
    {
        $branchId = $this->context->id();
        $tz = ($branchId === null ? null : $this->branches->timezone($branchId)) ?? (string) config('app.timezone');

        return CarbonImmutable::now($tz)->startOfDay();
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
