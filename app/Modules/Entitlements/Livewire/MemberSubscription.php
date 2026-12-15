<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Entitlements\Actions\RequestPause;
use App\Modules\Entitlements\Actions\WithdrawPauseRequest;
use App\Modules\Entitlements\Enums\PauseReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Queries\MemberRenewal;
use App\Modules\Entitlements\Queries\MemberRights;
use App\Modules\Organization\Contracts\Branches;
use App\Support\I18n\Translate;
use App\Support\Offers\OnlineRenewals;
use App\Support\Offers\RenewalRefused;
use App\Support\Offers\RenewalRequest;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * « Mon abonnement », sur le téléphone du client (lien de sa carte, sans compte) : l'abonnement
 * en cours, les jours restants, ce qui est déjà payé ensuite, les carnets, le renouvellement en
 * ligne « à la suite » et la demande de pause (feuilles du bas). Le client est retrouvé par le
 * jeton à chaque requête : un lien remplacé à l'accueil cesse aussitôt de marcher.
 */
final class MemberSubscription extends Component
{
    /** Demandes envoyées par un même client en une heure, au plus. */
    private const int TRIES = 5;

    #[Locked]
    public string $token;

    /** La feuille « Demander une pause » est ouverte. */
    public bool $asking = false;

    /** Premier jour de la pause (Y-m-d), durée en jours, catégorie de motif. */
    public string $from = '';

    public string $days = '';

    public string $why = 'travel';

    public string $error = '';

    /** La feuille « Renouveler » est ouverte ; la durée choisie (identifiant public). */
    public bool $renewing = false;

    public string $pick = '';

    /** Le renouvellement dont le client revient (page de paiement), à confirmer en haut. */
    #[Locked]
    public string $renewal = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $order = request()->query(OnlineRenewals::RETURN_PARAM);
        $this->renewal = is_string($order) && preg_match('/^[0-9A-Za-z]{26}$/', $order) === 1 ? $order : '';
    }

    public function openRenewal(MemberRights $query, MemberRenewal $renewals, Clients $clients): void
    {
        $offer = $this->renewalOffer($query, $renewals, $this->client($clients));
        $this->asking = false;
        $this->error = '';
        $this->renewing = $offer !== null;
        if ($offer === null) {
            return;
        }
        // La même durée que l'abonnement renouvelé, sinon la première proposée.
        $same = collect($offer['quotes'])->first(fn ($q): bool => $q->offer->code === $offer['base']->offer_code);
        $this->pick = ($same ?? $offer['quotes'][0])->offer->publicId;
    }

    public function renew(MemberRights $query, MemberRenewal $renewals, Clients $clients): void
    {
        $client = $this->client($clients);
        $offer = $this->renewalOffer($query, $renewals, $client);
        if ($offer === null || ! collect($offer['quotes'])->contains(fn ($q): bool => $q->offer->publicId === $this->pick)) {
            $this->error = Translate::text('entitlements::entitlements.member.renew_pick');

            return;
        }
        if (RateLimiter::tooManyAttempts('member-renew:'.$client->id, self::TRIES)) {
            $this->error = Translate::text('entitlements::entitlements.member.too_many');

            return;
        }
        RateLimiter::hit('member-renew:'.$client->id, 3600);

        try {
            $url = app(OnlineRenewals::class)->start(new RenewalRequest(
                $client->id,
                $offer['base']->branch_id,
                $offer['base']->offer_code,
                $this->pick,
                route('clients.card.phone', ['token' => $this->token]),
                app()->getLocale(),
            ));
        } catch (RenewalRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->redirect($url);
    }

    public function dismissRenewal(): void
    {
        $this->renewal = '';
    }

    public function ask(MemberRights $query, Clients $clients): void
    {
        $rights = $query->rights($this->client($clients)->id);
        $starts = $query->starts($rights);
        $this->error = '';
        $this->renewing = false;
        $this->asking = $starts !== [];
        $this->from = (string) array_key_first($starts);
        $this->why = PauseReason::Travel->value;
        $this->days = '';
        if ($starts !== []) {
            $lengths = $query->rules($starts[$this->from])->lengths();
            $this->days = (string) (in_array(14, $lengths, true) ? 14 : $lengths[0]);
        }
    }

    public function close(): void
    {
        $this->asking = false;
        $this->renewing = false;
        $this->error = '';
    }

    public function send(RequestPause $request, MemberRights $query, Clients $clients): void
    {
        $client = $this->client($clients);
        $rights = $query->rights($client->id);
        $starts = $query->starts($rights);
        $right = $starts[$this->from] ?? null;
        $why = PauseReason::tryFrom($this->why);
        if ($right === null || $why === null || ! in_array((int) $this->days, $query->rules($right)->lengths(), true)) {
            $this->error = Translate::text('entitlements::entitlements.member.pick');

            return;
        }
        if (RateLimiter::tooManyAttempts('member-pause:'.$client->id, self::TRIES)) {
            $this->error = Translate::text('entitlements::entitlements.member.too_many');

            return;
        }
        RateLimiter::hit('member-pause:'.$client->id, 3600);

        try {
            $request->handle($right, CarbonImmutable::createFromFormat('!Y-m-d', $this->from) ?: CarbonImmutable::now(), (int) $this->days, $why);
            $this->asking = false;
            $this->error = '';
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();
        }
    }

    public function withdraw(WithdrawPauseRequest $withdraw, MemberRights $query, Clients $clients): void
    {
        $pending = $query->request($this->client($clients)->id);
        if ($pending === null || ! $pending->isPending()) {
            return;
        }
        try {
            $withdraw->handle($pending);
        } catch (EntitlementRefused) {
            // Déjà répondue entre-temps : la réponse s'affiche.
        }
    }

    public function render(MemberRights $query, MemberRenewal $renewals, Clients $clients, Branches $branches): View
    {
        $client = $clients->byCardToken($this->token);
        if ($client === null) {
            return view('entitlements::livewire.member-gone');
        }
        $rights = $query->rights($client->id);
        $membership = $query->membership($rights);
        $renew = $membership !== null ? $this->offerFor($renewals, $membership['right'], $membership['next'], $client->id) : null;
        $request = $query->request($client->id);
        $starts = $query->starts($rights);
        $askable = $starts !== [] && $request?->isPending() !== true
            && collect($starts)->contains(fn (Entitlement $e): bool => $query->rules($e)->phoneRequests);

        return view('entitlements::livewire.member', [
            'membership' => $membership,
            'passes' => $query->passes($rights),
            'request' => $request,
            'requestPause' => $request?->pause_id !== null ? $request->entitlement->pauses->firstWhere('id', $request->pause_id) : null,
            'askable' => $askable,
            'branches' => $branches->names(),
            'sheet' => $this->asking && $starts !== [] && $membership !== null ? $this->sheet($query, $rights, $starts, $membership['right'], $membership['today']) : null,
            'renew' => $renew,
            'renewSheet' => $this->renewing && $renew !== null ? $this->renewSheet($renewals, $renew) : null,
            'returned' => $this->renewal !== '' && app()->bound(OnlineRenewals::class) ? app(OnlineRenewals::class)->state($this->renewal, $client->id) : null,
            'email' => (string) $client->email,
            'locale' => app()->getLocale(),
        ]);
    }

    /**
     * La feuille « Renouveler » : les durées, leur prix (au mois pour plusieurs mois), et les dates
     * de celle choisie.
     *
     * @param  array{quotes: list<PriceQuote>, startsOn: CarbonImmutable, today: CarbonImmutable, base: Entitlement}  $renew
     * @return array<string, mixed>
     */
    private function renewSheet(MemberRenewal $renewals, array $renew): array
    {
        $picked = collect($renew['quotes'])->first(fn (PriceQuote $q): bool => $q->offer->publicId === $this->pick) ?? $renew['quotes'][0];
        $rows = [];
        foreach ($renew['quotes'] as $quote) {
            $months = OfferTerms::months($quote->offer->durationValue, $quote->offer->durationUnit);
            $rows[] = [
                'quote' => $quote,
                'perMonth' => $months !== null && $months > 1 ? OfferTerms::perMonth($quote->price, $months) : null,
            ];
        }

        return [
            'rows' => $rows,
            'picked' => $picked,
            'startsOn' => $renew['startsOn'],
            'today' => $renew['today']->isSameDay($renew['startsOn']),
            'endsOn' => $renewals->endsOn($picked, $renew['startsOn']),
        ];
    }

    /**
     * @param  list<Entitlement>  $next
     * @return array{quotes: list<PriceQuote>, startsOn: CarbonImmutable, today: CarbonImmutable, base: Entitlement}|null
     */
    private function offerFor(MemberRenewal $renewals, Entitlement $shown, array $next, int $personId): ?array
    {
        // La suite est déjà payée : pas de deuxième renouvellement par mégarde (l'accueil le peut).
        if ($next !== []) {
            return null;
        }
        $offer = $renewals->offer($shown, $personId, app()->getLocale());

        return $offer === null ? null : $offer + ['base' => $shown];
    }

    /**
     * @return array{quotes: list<PriceQuote>, startsOn: CarbonImmutable, today: CarbonImmutable, base: Entitlement}|null
     */
    private function renewalOffer(MemberRights $query, MemberRenewal $renewals, ClientCard $client): ?array
    {
        $membership = $query->membership($query->rights($client->id));

        return $membership === null ? null : $this->offerFor($renewals, $membership['right'], $membership['next'], $client->id);
    }

    /**
     * La feuille « Demander une pause » : jours de départ, durées et motifs proposés, et ce que la
     * pause changerait (ou pourquoi elle n'est pas possible).
     *
     * @param  Collection<int, Entitlement>  $rights
     * @param  array<string, Entitlement>  $starts
     * @return array<string, mixed>
     */
    private function sheet(MemberRights $query, Collection $rights, array $starts, Entitlement $shown, CarbonImmutable $today): array
    {
        $from = array_key_exists($this->from, $starts) ? $this->from : (string) array_key_first($starts);
        $right = $starts[$from];
        $rules = $query->rules($right);
        $lengths = $rules->lengths();
        $days = in_array((int) $this->days, $lengths, true) ? (int) $this->days : (in_array(14, $lengths, true) ? 14 : $lengths[0]);
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $from) ?: CarbonImmutable::now();

        return [
            'starts' => array_map(fn (string $d): CarbonImmutable => CarbonImmutable::createFromFormat('!Y-m-d', $d) ?: CarbonImmutable::now(), array_combine(array_keys($starts), array_keys($starts))),
            'from' => $from,
            'right' => $right,
            'inNext' => $right->id !== $shown->id,
            'tomorrow' => $today->addDay()->toDateString(),
            'rules' => $rules,
            'lengths' => $lengths,
            'days' => $days,
            'reasons' => PauseReason::cases(),
            'outcome' => $query->outcome($rights, $right, $start, $days),
            'phoneOff' => ! $rules->phoneRequests,
        ];
    }

    private function client(Clients $clients): ClientCard
    {
        $client = $clients->byCardToken($this->token);
        abort_if($client === null, 404);

        return $client;
    }
}
