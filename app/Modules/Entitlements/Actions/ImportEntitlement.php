<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Data\ImportedRight;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Events\EntitlementGranted;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementPause;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reprend un abonnement d'un autre logiciel avec ses propres dates (pas celles que la formule
 * donnerait aujourd'hui) : le client garde exactement les jours qu'il avait. Une pause en cours
 * ou prévue vient avec : la fin du fichier l'inclut déjà, la fin de base est donc avancée d'autant.
 * Ni fermeture exceptionnelle ni décalage : ce que dit l'ancien logiciel fait foi.
 */
final readonly class ImportEntitlement
{
    public function handle(ImportedRight $input, ?int $by = null): Entitlement
    {
        $offer = $input->offer;
        $isPass = $offer->kind === OfferKind::Pass;
        $days = $this->pauseDays($input->pauseFrom, $input->pauseTo);

        return DB::transaction(function () use ($input, $offer, $isPass, $days, $by): Entitlement {
            $entitlement = Entitlement::query()->create([
                'person_id' => $input->personId,
                'branch_id' => $input->branchId,
                'offer_code' => $offer->code,
                'offer_name' => mb_substr($offer->name, 0, 190),
                'kind' => $offer->kind,
                'starts_on' => $input->startsOn->toDateString(),
                'base_ends_on' => $input->endsOn?->subDays($days)->toDateString(),
                'sessions_total' => $isPass ? $input->sessions : $offer->sessions,
                'all_branches' => $offer->allBranchesAccess,
                'pausable' => $offer->allowPause,
                'source' => EntitlementSource::Import,
                'source_ref' => $input->sourceRef,
                'created_by' => $by,
            ]);
            EntitlementEvent::query()->create([
                'entitlement_id' => $entitlement->id,
                'type' => 'granted',
                'data' => array_filter([
                    'offer' => $offer->code,
                    'starts_on' => $input->startsOn->toDateString(),
                    'ends_on' => $input->endsOn?->toDateString(),
                    'sessions' => $isPass ? $input->sessions : null,
                    'source' => EntitlementSource::Import->value,
                    'label' => mb_substr($input->label, 0, 120),
                ], fn ($v): bool => $v !== null),
                'created_by' => $by,
            ]);
            if ($input->pauseFrom !== null && $input->pauseTo !== null) {
                $this->pause($entitlement, $input->pauseFrom, $input->pauseTo, $input->pauseReason, $days, $by);
            }

            event(new EntitlementGranted($entitlement->id, $input->personId, $input->branchId, $offer->publicId, $offer->code));

            return $entitlement;
        });
    }

    /**
     * La pause d'un abonnement déjà repris (export « en pause » importé après celui des
     * abonnements) : sa fin reste celle du fichier.
     *
     * @throws EntitlementRefused
     */
    public function addPause(Entitlement $entitlement, CarbonImmutable $from, CarbonImmutable $to, string $reason, ?int $by = null): Entitlement
    {
        return DB::transaction(function () use ($entitlement, $from, $to, $reason, $by): Entitlement {
            /** @var Entitlement $locked */
            $locked = Entitlement::query()->withoutGlobalScope('branch')->lockForUpdate()->findOrFail($entitlement->id);
            if ($locked->source !== EntitlementSource::Import || $locked->pauses()->exists() || $locked->base_ends_on === null) {
                throw EntitlementRefused::because('import_pause_taken');
            }
            $days = $this->pauseDays($from, $to);
            $locked->forceFill(['base_ends_on' => $locked->base_ends_on->subDays($days)->toDateString()])->save();
            $this->pause($locked, $from, $to, $reason, $days, $by);

            return $locked->refresh();
        });
    }

    private function pause(Entitlement $entitlement, CarbonImmutable $from, CarbonImmutable $to, string $reason, int $days, ?int $by): void
    {
        EntitlementPause::query()->create([
            'entitlement_id' => $entitlement->id,
            'starts_on' => $from->toDateString(),
            'ends_on' => $to->toDateString(),
            'reason' => trim($reason) === '' ? null : mb_substr(trim($reason), 0, 255),
            'created_by' => $by,
        ]);
        EntitlementEvent::query()->create([
            'entitlement_id' => $entitlement->id,
            'type' => 'paused',
            'data' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'days' => $days, 'source' => EntitlementSource::Import->value],
            'created_by' => $by,
        ]);
    }

    private function pauseDays(?CarbonImmutable $from, ?CarbonImmutable $to): int
    {
        return $from === null || $to === null ? 0 : (int) $from->diffInDays($to) + 1;
    }
}
