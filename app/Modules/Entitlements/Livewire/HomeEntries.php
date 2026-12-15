<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Entitlements\Support\EntitlementEntries;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Accueil du comptoir : « Entrées du jour », le nombre et les dernières, avec la séance comptée
 * pour un carnet. Se met à jour à chaque scan ou « Entrée ».
 */
final class HomeEntries extends Component
{
    private const int SHOWN = 8;

    #[On('entry-changed')]
    public function refresh(): void {}

    public function render(BranchContext $context, Branches $branches, Clients $clients): View
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return view('entitlements::livewire.home-entries', ['rows' => [], 'count' => 0, 'more' => 0]);
        }

        $timezone = $branches->timezone($branchId) ?? (string) config('app.timezone');
        $from = CarbonImmutable::now($timezone)->startOfDay()->utc();
        $query = EntitlementEntry::query()->where('entered_at', '>=', $from)->where('entered_at', '<', $from->addDay());
        $count = (clone $query)->whereNull('undone_at')->count();
        $entries = $query->with('entitlement.pauses')->orderByDesc('entered_at')->orderByDesc('id')->limit(self::SHOWN)->get();
        $cards = $clients->findMany(array_values(array_unique($entries->map(fn (EntitlementEntry $e): int => $e->person_id)->all())));

        $rows = [];
        foreach ($entries as $entry) {
            $seen = EntitlementEntries::present($entry);
            $card = $cards[$entry->person_id] ?? null;
            $rows[] = [
                'id' => $entry->public_id,
                'time' => $entry->entered_at->setTimezone($timezone)->format('H:i'),
                'name' => $card->name ?? '',
                'url' => $card === null ? null : route('clients.show', $card->publicId),
                'what' => match (true) {
                    $seen->undoneAt !== null => __('entitlements::entitlements.entries.undone_short'),
                    $seen->session !== null => trans_choice('entitlements::entitlements.entries.left_short', (int) $seen->sessionsLeft, ['offer' => $seen->offerName, 'count' => (int) $seen->sessionsLeft]),
                    default => $seen->offerName,
                },
                'undone' => $seen->undoneAt !== null,
                'low' => $seen->sessionsLeft !== null && $seen->sessionsLeft <= 2 && $seen->undoneAt === null,
            ];
        }

        return view('entitlements::livewire.home-entries', ['rows' => $rows, 'count' => $count, 'more' => max(0, $count - count(array_filter($rows, fn (array $r): bool => ! $r['undone'])))]);
    }
}
