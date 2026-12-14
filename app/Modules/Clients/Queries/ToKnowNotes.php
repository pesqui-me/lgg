<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Enums\NoteAudience;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Support\ClientToday;
use Illuminate\Support\Collection;

/**
 * Les notes « à savoir » d'un client pour la personne connectée : épinglées, et rappels arrivés à
 * leur date dans le fuseau de la succursale, parmi les notes qu'elle a le droit de lire. Les
 * mêmes en tête de fiche, au scan et à la caisse.
 */
final readonly class ToKnowNotes
{
    public function __construct(
        private ClientToday $today,
    ) {}

    /**
     * Épinglées d'abord (les plus récentes en tête), puis les rappels du plus ancien au plus récent.
     *
     * @return Collection<int, ClientNote>
     */
    public function for(int $personId): Collection
    {
        $today = $this->today->date();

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

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
