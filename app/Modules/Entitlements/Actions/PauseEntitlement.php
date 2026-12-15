<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Enums\PauseReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Entitlements\Queries\BranchRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Met un abonnement en pause : la date de fin recule d'autant, et les abonnements déjà payés
 * qui suivent aussi. Règles de la succursale (fixées par la direction) : durée d'une pause entre
 * un minimum et un maximum, une seule pause par mois civil et par client ; une pause médicale,
 * avec un certificat valable sur la fiche, peut aller au-delà (jusqu'au maximum médical) et ne
 * compte pas dans « une par mois ». Pas de pause dans le passé, ni hors de l'abonnement, ni
 * qui en chevauche une autre.
 */
final readonly class PauseEntitlement
{
    public function __construct(
        private BranchRules $rules,
        private BranchToday $today,
        private ShiftFollowing $shift,
        private Clients $clients,
    ) {}

    public function handle(
        Entitlement $entitlement,
        CarbonImmutable $startsOn,
        int $days,
        ?string $reason = null,
        ?int $by = null,
        ?PauseReason $code = null,
        bool $medical = false,
    ): EntitlementPause {
        $startsOn = $startsOn->startOfDay();
        $refused = $this->refusal($entitlement, $startsOn, $days, $medical);
        if ($refused !== null) {
            throw $refused;
        }
        $endsOn = $startsOn->addDays($days - 1);

        return DB::transaction(function () use ($entitlement, $startsOn, $endsOn, $days, $reason, $by, $code, $medical): EntitlementPause {
            $oldEnd = $entitlement->endsOn();
            $pause = EntitlementPause::query()->create([
                'entitlement_id' => $entitlement->id,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
                'reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null,
                'reason_code' => $code,
                'medical' => $medical,
                'created_by' => $by,
            ]);
            // Le motif reste sur la pause (effacé avec le client), jamais dans l'historique, qui ne s'efface pas.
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

    /**
     * Pourquoi cette pause n'est pas possible, sans rien enregistrer (le tiroir de la fiche le
     * dit avant qu'on confirme) ; null si elle l'est.
     */
    public function refusal(Entitlement $entitlement, CarbonImmutable $startsOn, int $days, bool $medical = false): ?EntitlementRefused
    {
        $startsOn = $startsOn->startOfDay();
        $entitlement->loadMissing('pauses');
        if (! $entitlement->isPausable() || $entitlement->cancelled_at !== null) {
            return EntitlementRefused::because('pause_not_allowed');
        }
        if ($startsOn->lt($this->today->handle($entitlement->branch_id))) {
            return EntitlementRefused::because('pause_in_past');
        }
        $ends = $entitlement->endsOn();
        if ($entitlement->statusOn($startsOn) !== EntitlementStatus::Active && $entitlement->statusOn($startsOn) !== EntitlementStatus::Paused) {
            return EntitlementRefused::because('pause_outside', ['from' => self::day($entitlement->starts_on), 'to' => self::day($ends)]);
        }

        $rules = $this->rules->pause($entitlement->branch_id);
        if ($days < $rules->min) {
            return EntitlementRefused::because('pause_too_short', ['min' => $rules->min]);
        }
        if ($medical) {
            if (! $rules->medical) {
                return EntitlementRefused::because('pause_medical_off');
            }
            if ($this->clients->medicalCertificate($entitlement->person_id, $startsOn) === null) {
                return EntitlementRefused::because('pause_medical_certificate');
            }
            if ($days > $rules->medicalMax) {
                return EntitlementRefused::because('pause_too_long', ['max' => $rules->medicalMax]);
            }
        } elseif ($days > $rules->max) {
            return EntitlementRefused::because('pause_too_long', ['max' => $rules->max]);
        }

        $endsOn = $startsOn->addDays($days - 1);
        foreach ($entitlement->pauses as $pause) {
            if ($startsOn->lte($pause->ends_on) && $endsOn->gte($pause->starts_on)) {
                return EntitlementRefused::because('pause_overlap', ['from' => self::day($pause->starts_on), 'to' => self::day($pause->ends_on)]);
            }
        }

        if ($rules->onePerMonth && ! $medical) {
            $taken = EntitlementPause::query()
                ->whereIn('entitlement_id', Entitlement::query()->withoutGlobalScope('branch')->where('person_id', $entitlement->person_id)->select('id'))
                ->where('medical', false)
                ->whereBetween('starts_on', [$startsOn->startOfMonth()->toDateString(), $startsOn->endOfMonth()->toDateString()])
                ->exists();
            if ($taken) {
                return EntitlementRefused::because('pause_month', ['month' => $startsOn->settings(['locale' => app()->getLocale()])->isoFormat('MMMM')]);
            }
        }

        return null;
    }

    private static function day(?CarbonImmutable $day): string
    {
        return $day?->settings(['locale' => app()->getLocale()])->isoFormat('D MMM') ?? '';
    }
}
