<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Met un abonnement en pause : la date de fin recule d'autant, et les abonnements déjà payés
 * qui suivent aussi. Durée minimale et quota de jours par droit réglables par succursale ; pas
 * de pause dans le passé ni de chevauchement.
 */
final readonly class PauseEntitlement
{
    public function __construct(
        private Settings $settings,
        private BranchToday $today,
        private ShiftFollowing $shift,
    ) {}

    public function handle(Entitlement $entitlement, CarbonImmutable $startsOn, int $days, ?string $reason = null, ?int $by = null): EntitlementPause
    {
        $startsOn = $startsOn->startOfDay();
        if (! $entitlement->isPausable()) {
            throw EntitlementRefused::because('pause_not_allowed');
        }
        $status = $entitlement->statusOn($startsOn);
        if (in_array($status, [EntitlementStatus::Cancelled, EntitlementStatus::Expired], true)) {
            throw EntitlementRefused::because('pause_not_allowed');
        }
        if ($startsOn->lt($this->today->handle($entitlement->branch_id))) {
            throw EntitlementRefused::because('pause_in_past');
        }

        $min = (int) $this->settings->get('entitlements.pause_min_days', $entitlement->branch_id);
        $max = (int) $this->settings->get('entitlements.pause_max_days', $entitlement->branch_id);
        $left = $max - $entitlement->pausedDays();
        if ($days < max(1, $min)) {
            throw EntitlementRefused::because('pause_too_short', ['min' => $min]);
        }
        if ($days > $left) {
            throw EntitlementRefused::because('pause_quota', ['left' => max(0, $left)]);
        }

        $endsOn = $startsOn->addDays($days - 1);
        foreach ($entitlement->pauses as $pause) {
            if ($startsOn->lte($pause->ends_on) && $endsOn->gte($pause->starts_on)) {
                throw EntitlementRefused::because('pause_overlap');
            }
        }

        return DB::transaction(function () use ($entitlement, $startsOn, $endsOn, $days, $reason, $by): EntitlementPause {
            $oldEnd = $entitlement->endsOn();
            $pause = EntitlementPause::query()->create([
                'entitlement_id' => $entitlement->id,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
                'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
                'created_by' => $by,
            ]);
            EntitlementEvent::query()->create([
                'entitlement_id' => $entitlement->id,
                'type' => 'paused',
                'data' => ['from' => $startsOn->toDateString(), 'to' => $endsOn->toDateString(), 'days' => $days],
                'created_by' => $by,
            ]);
            $entitlement->unsetRelation('pauses');
            // Les abonnements déjà payés « à la suite » reculent d'autant.
            if ($oldEnd !== null) {
                $this->shift->handle($entitlement, $oldEnd, $by);
            }

            return $pause;
        });
    }
}
