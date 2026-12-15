<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Entitlements\Actions\RequestPause;
use App\Modules\Entitlements\Actions\WithdrawPauseRequest;
use App\Modules\Entitlements\Enums\PauseReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Queries\MemberRights;
use App\Modules\Organization\Contracts\Branches;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * « Mon abonnement », sur le téléphone du client (lien de sa carte, sans compte) : l'abonnement
 * en cours, les jours restants, ce qui est déjà payé ensuite, les carnets, et la demande de pause
 * (feuille du bas). Le client est retrouvé par le jeton à chaque requête : un lien remplacé à
 * l'accueil cesse aussitôt de marcher.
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

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    public function ask(MemberRights $query, Clients $clients): void
    {
        $rights = $query->rights($this->client($clients)->id);
        $starts = $query->starts($rights);
        $this->error = '';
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

    public function render(MemberRights $query, Clients $clients, Branches $branches): View
    {
        $client = $clients->byCardToken($this->token);
        if ($client === null) {
            return view('entitlements::livewire.member-gone');
        }
        $rights = $query->rights($client->id);
        $membership = $query->membership($rights);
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
            'locale' => app()->getLocale(),
        ]);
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
