<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Enums\PauseReason;
use App\Modules\Entitlements\Events\PauseRequested;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementPauseRequest;
use App\Modules\Entitlements\Queries\BranchRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Le client demande une pause depuis son téléphone (« Mon abonnement »). La demande suit les
 * mêmes règles qu'une pause posée à l'accueil (durée, une par mois, pas de chevauchement), sans
 * exception médicale : celle-ci se voit à l'accueil, certificat en main. Une seule demande en
 * attente à la fois. L'accueil et le gérant de la succursale ont un élément « à traiter ».
 */
final readonly class RequestPause
{
    public function __construct(
        private BranchRules $rules,
        private PauseEntitlement $pause,
        private Clients $clients,
    ) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(Entitlement $entitlement, CarbonImmutable $startsOn, int $days, ?PauseReason $code = null): EntitlementPauseRequest
    {
        $startsOn = $startsOn->startOfDay();
        if (! $this->rules->pause($entitlement->branch_id)->phoneRequests) {
            throw EntitlementRefused::because('pause_request_off');
        }
        $refused = $this->pause->refusal($entitlement, $startsOn, $days);
        if ($refused !== null) {
            throw $refused;
        }

        $request = DB::transaction(function () use ($entitlement, $startsOn, $days, $code): EntitlementPauseRequest {
            // Deux envois du même téléphone au même instant : la fiche est verrouillée le temps de vérifier.
            Entitlement::query()->withoutGlobalScope('branch')->whereKey($entitlement->id)->lockForUpdate()->first();
            if (EntitlementPauseRequest::query()->withoutGlobalScope('branch')->pending()->where('person_id', $entitlement->person_id)->exists()) {
                throw EntitlementRefused::because('pause_request_pending');
            }
            $request = EntitlementPauseRequest::query()->create([
                'entitlement_id' => $entitlement->id,
                'person_id' => $entitlement->person_id,
                'branch_id' => $entitlement->branch_id,
                'starts_on' => $startsOn->toDateString(),
                'days' => $days,
                'reason_code' => $code,
            ]);
            // Le motif reste sur la demande (effacé avec le client), jamais dans l'historique.
            EntitlementEvent::query()->create([
                'entitlement_id' => $entitlement->id,
                'type' => 'pause_requested',
                'data' => ['from' => $startsOn->toDateString(), 'to' => $startsOn->addDays($days - 1)->toDateString(), 'days' => $days],
                'created_by' => null,
            ]);

            return $request;
        });

        $client = $this->clients->findById($entitlement->person_id);
        PauseRequested::dispatch(
            $request->public_id,
            $entitlement->branch_id,
            $client->name ?? '',
            $entitlement->offer_name,
            $startsOn->settings(['locale' => (string) config('app.locale')])->isoFormat('ddd D MMM'),
            $days,
            $client === null ? '' : route('clients.show', $client->publicId, false).'#demande-pause',
        );

        return $request;
    }
}
