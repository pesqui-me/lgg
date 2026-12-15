<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use Illuminate\Support\Facades\DB;

/**
 * Le client revient plus tôt : la pause en cours s'arrête hier (seuls les jours réellement
 * en pause repoussent la fin). Une pause pas encore commencée est retirée. Les abonnements
 * déjà payés qui suivent avancent d'autant.
 */
final readonly class ResumeEntitlement
{
    public function __construct(
        private BranchToday $today,
        private ShiftFollowing $shift,
    ) {}

    public function handle(Entitlement $entitlement, ?int $by = null): void
    {
        $today = $this->today->handle($entitlement->branch_id);
        $pause = $entitlement->pauses->first(fn ($p): bool => $p->ends_on->gte($today));
        if ($pause === null) {
            throw EntitlementRefused::because('no_pause');
        }

        DB::transaction(function () use ($entitlement, $pause, $today, $by): void {
            $oldEnd = $entitlement->endsOn();
            $before = ['from' => $pause->starts_on->toDateString(), 'to' => $pause->ends_on->toDateString()];
            if ($pause->starts_on->gte($today)) {
                $pause->delete();
                $after = null;
            } else {
                $pause->ends_on = $today->subDay();
                $pause->save();
                $after = $pause->ends_on->toDateString();
            }
            EntitlementEvent::query()->create([
                'entitlement_id' => $entitlement->id,
                'type' => 'resumed',
                'data' => $before + ['ended_on' => $after],
                'created_by' => $by,
            ]);
            $entitlement->unsetRelation('pauses');
            // Les abonnements déjà payés « à la suite » avancent d'autant.
            if ($oldEnd !== null) {
                $this->shift->handle($entitlement, $oldEnd, $by);
            }
        });
    }
}
