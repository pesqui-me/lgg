<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Events\EntitlementGranted;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Ouvre un droit d'accès à partir d'une offre vendue dans la succursale. Un début dans le
 * futur en fait une prévente : rien d'autre à faire, le statut passera seul à « actif ».
 *
 * Une prévente se vend au plus tant de jours à l'avance (réglage de la succursale) ; au-delà,
 * seul le début « à la suite » de ce que le client a déjà payé est accepté. La reprise d'un
 * ancien système garde ses dates.
 *
 * Un abonnement qui couvre une fermeture exceptionnelle déjà notée recule d'autant.
 *
 * Une découverte ne se vend qu'une fois par personne, et seulement à qui n'a encore jamais
 * eu d'abonnement ni de carnet.
 */
final readonly class GrantEntitlement
{
    public function __construct(
        private Offers $offers,
        private Clients $clients,
        private ComputeBaseEnd $baseEnd,
        private BranchRules $rules,
        private BranchToday $today,
        private OfferHolders $holders,
        private ApplyClosuresToRight $closures,
    ) {}

    public function handle(GrantInput $input, ?int $by = null): Entitlement
    {
        $client = $this->clients->findById($input->personId);
        if ($client === null || $client->id !== $input->personId) {
            throw EntitlementRefused::because('unknown_client');
        }
        $offer = $this->offers->find($input->offerPublicId, $input->branchId, (string) config('app.locale'));
        if ($offer === null) {
            throw EntitlementRefused::because('offer_not_sold');
        }
        if ($offer->kind === OfferKind::Trial) {
            $this->checkTrial($input->personId);
        }
        if ($input->source !== EntitlementSource::Import) {
            $this->checkWindow($input);
        }

        return DB::transaction(function () use ($input, $offer, $by): Entitlement {
            $entitlement = Entitlement::query()->create([
                'person_id' => $input->personId,
                'branch_id' => $input->branchId,
                'offer_code' => $offer->code,
                'offer_name' => mb_substr($offer->name, 0, 190),
                'kind' => $offer->kind,
                'starts_on' => $input->startsOn->toDateString(),
                'base_ends_on' => $this->baseEnd->handle($input->startsOn, $offer->kind, $offer->durationValue, $offer->durationUnit)?->toDateString(),
                'sessions_total' => $offer->sessions,
                'all_branches' => $offer->allBranchesAccess,
                'pausable' => $offer->allowPause,
                'source' => $input->source,
                'source_ref' => $input->sourceRef,
                'created_by' => $by,
            ]);
            EntitlementEvent::query()->create([
                'entitlement_id' => $entitlement->id,
                'type' => 'granted',
                'data' => ['offer' => $offer->code, 'starts_on' => $input->startsOn->toDateString(), 'source' => $input->source->value],
                'created_by' => $by,
            ]);

            // Une fermeture déjà notée qu'il couvre (Noël…) : il gagne les mêmes jours que les autres.
            if ($input->source !== EntitlementSource::Import) {
                $this->closures->handle($entitlement, $by);
            }

            event(new EntitlementGranted($entitlement->id, $input->personId, $input->branchId, $offer->publicId, $offer->code));

            return $entitlement;
        });
    }

    private function checkWindow(GrantInput $input): void
    {
        $today = $this->today->handle($input->branchId);
        $days = $this->rules->presaleDays($input->branchId);
        $last = $today->addDays($days);
        $after = $this->holders->standing($input->personId, $today->toDateString())->nextStart($today->toDateString());
        if ($after !== null && CarbonImmutable::parse($after)->gt($last)) {
            $last = CarbonImmutable::parse($after);
        }
        if ($input->startsOn->startOfDay()->gt($last)) {
            throw EntitlementRefused::because('start_too_far', ['date' => $last->translatedFormat('j F Y'), 'days' => $days]);
        }
    }

    /**
     * Les droits annulés (vente remboursée) ne comptent pas : la personne n'en a pas profité.
     */
    private function checkTrial(int $personId): void
    {
        $previous = Entitlement::query()
            ->withoutGlobalScope('branch')
            ->where('person_id', $personId)
            ->whereNull('cancelled_at')
            ->whereIn('kind', [OfferKind::Trial->value, OfferKind::Membership->value, OfferKind::Pass->value])
            ->orderBy('starts_on')
            ->get(['kind', 'starts_on']);

        $trial = $previous->firstWhere('kind', OfferKind::Trial);
        if ($trial !== null) {
            throw EntitlementRefused::because('trial_used', ['date' => $trial->starts_on->translatedFormat('j F Y')]);
        }
        if ($previous->isNotEmpty()) {
            throw EntitlementRefused::because('trial_new_clients_only');
        }
    }
}
