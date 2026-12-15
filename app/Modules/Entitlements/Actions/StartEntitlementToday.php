<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use Illuminate\Support\Facades\DB;

/**
 * Une prévente commence plus tôt que prévu (le client est venu avant la date) : le début passe à
 * aujourd'hui et la fin avance d'autant ; les abonnements qui la suivaient avancent aussi.
 *
 * Si un autre abonnement court encore, ses jours restants seraient perdus : il faut le confirmer.
 */
final readonly class StartEntitlementToday
{
    public function __construct(
        private BranchToday $today,
        private ShiftFollowing $shift,
    ) {}

    /**
     * @param  bool  $loseDays  l'accueil a vu les jours perdus de l'abonnement en cours et confirme
     */
    public function handle(Entitlement $entitlement, bool $loseDays = false, ?int $by = null): void
    {
        $today = $this->today->handle($entitlement->branch_id);
        if ($entitlement->statusOn($today) !== EntitlementStatus::Scheduled) {
            throw EntitlementRefused::because('start_not_scheduled');
        }
        $lost = $this->lostDays($entitlement);
        if ($lost > 0 && ! $loseDays) {
            throw EntitlementRefused::because('start_loses_days', ['count' => $lost]);
        }

        DB::transaction(function () use ($entitlement, $today, $lost, $by): void {
            $oldEnd = $entitlement->endsOn();
            $from = $entitlement->starts_on;
            $delta = (int) $from->diffInDays($today, false);
            $entitlement->starts_on = $today;
            if ($entitlement->base_ends_on !== null) {
                $entitlement->base_ends_on = $entitlement->base_ends_on->addDays($delta);
            }
            $entitlement->save();
            EntitlementEvent::query()->create([
                'entitlement_id' => $entitlement->id,
                'type' => 'started_early',
                'data' => ['from' => $from->toDateString(), 'to' => $today->toDateString(), 'lost' => $lost],
                'created_by' => $by,
            ]);
            if ($oldEnd !== null) {
                $this->shift->handle($entitlement, $oldEnd, $by);
            }
        });
    }

    /**
     * Les jours encore payés, à partir d'aujourd'hui, des autres abonnements qui courent : ils se
     * chevaucheraient avec celui-ci. Un carnet ou une séance ne chevauche rien : ils se consomment
     * à l'entrée.
     */
    public function lostDays(Entitlement $entitlement): int
    {
        if ($entitlement->kind !== OfferKind::Membership) {
            return 0;
        }
        $today = $this->today->handle($entitlement->branch_id);
        $others = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')
            ->where('person_id', $entitlement->person_id)
            ->where('id', '!=', $entitlement->id)
            ->where('kind', OfferKind::Membership->value)
            ->whereNull('cancelled_at')
            ->whereDate('starts_on', '<=', $today->toDateString())
            ->get();

        $lost = 0;
        foreach ($others as $other) {
            $ends = $other->endsOn();
            if ($ends !== null && $ends->gte($today) && in_array($other->statusOn($today), [EntitlementStatus::Active, EntitlementStatus::Paused], true)) {
                $lost = max($lost, (int) $today->diffInDays($ends) + 1);
            }
        }

        return $lost;
    }
}
