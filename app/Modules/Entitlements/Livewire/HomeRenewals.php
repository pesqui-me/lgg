<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Queries\EndingRights;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Accueils : « À relancer », les abonnements qui finissent dans les 7 prochains jours.
 */
final class HomeRenewals extends Component
{
    public const int DAYS = 7;

    /** Visages montrés avant « +N ». */
    private const int FACES = 5;

    public function render(EndingRights $ending, Clients $clients, BranchContext $context): View
    {
        $branchId = $context->id();
        $rights = [];
        $faces = [];

        if ($branchId !== null) {
            $today = $ending->today($branchId);
            $rights = $ending->between($branchId, $today, $today->addDays(self::DAYS));
            $cards = $clients->findMany(array_map(fn ($r): int => $r->personId, array_slice($rights, 0, self::FACES)));
            foreach (array_slice($rights, 0, self::FACES) as $right) {
                if (isset($cards[$right->personId])) {
                    $faces[] = ['name' => $cards[$right->personId]->name, 'initials' => self::initials($cards[$right->personId]->name)];
                }
            }
        }

        return view('entitlements::livewire.home-renewals', [
            'total' => count($rights),
            'today' => count(array_filter($rights, fn ($r): bool => $r->daysLeft === 0)),
            'faces' => $faces,
            'more' => max(0, count($rights) - count($faces)),
            'days' => self::DAYS,
        ]);
    }

    private static function initials(string $name): string
    {
        $words = preg_split('/[\s\-]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_map(fn (string $w): string => mb_strtoupper(mb_substr($w, 0, 1)), array_slice($words, 0, 2)));
    }
}
