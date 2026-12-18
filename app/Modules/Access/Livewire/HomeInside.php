<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire;

use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\Room;
use App\Modules\Clients\Contracts\Clients;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Accueil (comptoir et gérant) : combien de clients sont en salle en ce moment, les derniers
 * entrés, et le lien vers « En salle ». Se met à jour à chaque scan.
 */
final class HomeInside extends Component
{
    private const int SHOWN = 5;

    #[On('entry-changed')]
    public function refresh(): void {}

    public function render(BranchContext $context, Room $room, Clients $clients): View
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return view('access::livewire.home-inside', ['count' => 0, 'rows' => []]);
        }

        $now = CarbonImmutable::now();
        $timezone = $room->timezone($branchId);
        $inside = $room->inside($branchId, $now);
        $shown = array_slice($inside, 0, self::SHOWN);
        $cards = $clients->findMany(array_map(fn (Passage $p): int => (int) $p->person_id, $shown));

        return view('access::livewire.home-inside', [
            'count' => count($inside),
            'rows' => array_map(fn (Passage $p): array => [
                'id' => $p->public_id,
                'name' => $cards[(int) $p->person_id]->name ?? '',
                'time' => $p->happened_at->setTimezone($timezone)->format('H:i'),
            ], $shown),
        ]);
    }
}
