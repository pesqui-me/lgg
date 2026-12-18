<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Events\CardLent;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Access\Queries\Room;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Organization\Contracts\Branches;
use Illuminate\Support\Facades\Route;

/**
 * Carte prêtée ? Une entrée notée alors que la même carte est entrée dans une autre salle depuis
 * moins de 30 minutes (réglable), ou que le client y est encore « en salle », est signalée : la
 * ligne du journal le dit et le gérant est prévenu. Rien n'est bloqué : la photo tranche.
 */
final readonly class FlagLentCard
{
    public function __construct(
        private AccessRules $rules,
        private Room $room,
        private Clients $clients,
        private Branches $branches,
    ) {}

    public function handle(Passage $in): ?Passage
    {
        $minutes = $this->rules->lentMinutes($in->branch_id);
        $personId = $in->person_id;
        if ($minutes === 0 || $in->kind !== PassageKind::In || $personId === null || $in->lent_from_id !== null) {
            return null;
        }
        $at = $in->happened_at;
        // Les entrées récentes ailleurs : assez loin pour « encore en salle » (durée la plus longue).
        $others = Passage::query()->withoutGlobalScope('branch')
            ->where('person_id', $personId)
            ->where('kind', PassageKind::In->value)
            ->where('branch_id', '!=', $in->branch_id)
            ->whereNull('cancelled_at')
            ->whereBetween('happened_at', [$at->subMinutes(max($minutes, AccessRules::STAY_MAX)), $at])
            ->orderByDesc('happened_at')->orderByDesc('id')
            ->get();
        $other = $others->first(fn (Passage $p): bool => $p->happened_at->diffInMinutes($at) < $minutes
            || $this->room->entranceOf($personId, $p->branch_id, $at)?->id === $p->id);
        if ($other === null) {
            return null;
        }

        $in->forceFill(['lent_from_id' => $other->id])->save();
        $names = $this->branches->names([$in->branch_id, $other->branch_id]);
        event(new CardLent(
            $in->branch_id,
            $names[$in->branch_id] ?? '',
            $this->clients->findById($personId)->name ?? '',
            $names[$other->branch_id] ?? '',
            (string) max(1, (int) $other->happened_at->diffInMinutes($at)),
            Route::has('access.index') ? route('access.index', ['tab' => 'log', 'filter' => 'lent']) : '',
        ));

        return $in;
    }
}
