<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Data\FollowUp;
use App\Modules\Entitlements\Queries\FollowUps;
use App\Support\Branches\BranchContext;
use App\Support\Ui\Initials;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Accueils : « À relancer », les abonnements qui finissent dans les 7 prochains jours (ou dont le
 * rappel tombe aujourd'hui), comme sur Relances : sans ceux qui ont déjà répondu.
 */
final class HomeRenewals extends Component
{
    public const int DAYS = FollowUps::WINDOW;

    /** Visages montrés avant « +N ». */
    private const int FACES = 5;

    public function render(FollowUps $followUps, Clients $clients, BranchContext $context): View
    {
        $branchId = $context->id();
        $rights = [];
        $faces = [];

        if ($branchId !== null) {
            $rights = array_values(array_filter($followUps->ending($branchId), fn (FollowUp $f): bool => $f->due !== null || ($f->daysLeft ?? -1) >= 0));
            $cards = $clients->findMany(array_map(fn ($r): int => $r->personId, array_slice($rights, 0, self::FACES)));
            foreach (array_slice($rights, 0, self::FACES) as $right) {
                if (isset($cards[$right->personId])) {
                    $faces[] = ['name' => $cards[$right->personId]->name, 'initials' => Initials::of($cards[$right->personId]->name)];
                }
            }
        }

        return view('entitlements::livewire.home-renewals', [
            'total' => count($rights),
            'today' => count(array_filter($rights, fn (FollowUp $f): bool => $f->daysLeft === 0 || $f->due !== null)),
            'faces' => $faces,
            'more' => max(0, count($rights) - count($faces)),
            'days' => self::DAYS,
        ]);
    }
}
