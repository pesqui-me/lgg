<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Data\PauseRules;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Entitlements\Models\EntitlementPauseRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Ce que le client voit de ses droits sur son téléphone (« Mon abonnement ») : l'abonnement en
 * cours (ou le prochain, ou le dernier), les jours restants, ce qui est déjà payé ensuite, ses
 * carnets, sa demande de pause et, pour en demander une, les jours de départ possibles.
 */
final readonly class MemberRights
{
    /** Une réponse de l'accueil reste affichée tant de jours. */
    public const int ANSWER_DAYS = 7;

    /** Jours de départ proposés pour une pause : demain, puis les lundis suivants. */
    public const int STARTS = 4;

    public function __construct(
        private BranchToday $today,
        private BranchRules $rules,
        private PauseEntitlement $pause,
        private PausePreview $preview,
    ) {}

    /**
     * Les droits du client, annulés exclus, pauses et séances comptées.
     *
     * @return Collection<int, Entitlement>
     */
    public function rights(int $personId): Collection
    {
        return Entitlement::withSessionsUsed(Entitlement::query()->withoutGlobalScope('branch'))
            ->with(['pauses', 'closureRights.closure'])
            ->where('person_id', $personId)
            ->whereNull('cancelled_at')
            ->orderBy('starts_on')->orderBy('id')
            ->get();
    }

    /**
     * L'abonnement à montrer : en cours (actif ou en pause), sinon le prochain déjà payé, sinon
     * le dernier fini.
     *
     * @param  Collection<int, Entitlement>  $rights
     * @return array{right: Entitlement, state: 'active'|'paused'|'scheduled'|'ended', today: CarbonImmutable, left: int|null, used: int, pause: EntitlementPause|null, next: list<Entitlement>}|null
     */
    public function membership(Collection $rights): ?array
    {
        $memberships = $rights->filter(fn (Entitlement $e): bool => $e->kind === OfferKind::Membership)->values();
        $status = fn (Entitlement $e): EntitlementStatus => $e->statusOn($this->today->handle($e->branch_id));

        $right = $memberships->first(fn (Entitlement $e): bool => in_array($status($e), [EntitlementStatus::Active, EntitlementStatus::Paused], true))
            ?? $memberships->first(fn (Entitlement $e): bool => $status($e) === EntitlementStatus::Scheduled)
            ?? $memberships->filter(fn (Entitlement $e): bool => $status($e) === EntitlementStatus::Expired)
                ->sortByDesc(fn (Entitlement $e): string => $e->endsOn()?->toDateString() ?? '')->first();
        if ($right === null) {
            return null;
        }

        $today = $this->today->handle($right->branch_id);
        $state = match ($status($right)) {
            EntitlementStatus::Active => 'active',
            EntitlementStatus::Paused => 'paused',
            EntitlementStatus::Scheduled => 'scheduled',
            default => 'ended',
        };
        $ends = $right->endsOn();
        // La pause en cours, sinon la prochaine.
        $pause = $right->pauseOn($today) ?? $right->pauses->sortBy('starts_on')->first(fn (EntitlementPause $p): bool => $p->starts_on->gt($today));
        $left = null;
        if ($ends !== null && ($state === 'active' || $state === 'paused')) {
            // En pause : les jours qui restent à partir de la reprise.
            $from = $state === 'paused' && $pause !== null ? $pause->ends_on->addDay() : $today;
            $left = max(0, (int) $from->diffInDays($ends) + 1);
        }

        return [
            'right' => $right,
            'state' => $state,
            'today' => $today,
            'left' => $left,
            'used' => $state === 'active' || $state === 'paused' ? max(0, (int) $right->starts_on->diffInDays($today)) : 0,
            'pause' => $pause,
            'next' => $state === 'ended' ? [] : $this->chain($rights, $right),
        ];
    }

    /**
     * Les carnets valables aujourd'hui, avec leurs séances restantes.
     *
     * @param  Collection<int, Entitlement>  $rights
     * @return list<Entitlement>
     */
    public function passes(Collection $rights): array
    {
        return array_values($rights->filter(fn (Entitlement $e): bool => $e->kind === OfferKind::Pass
            && $e->statusOn($this->today->handle($e->branch_id)) === EntitlementStatus::Active)->all());
    }

    /**
     * La demande de pause à montrer : celle qui attend, ou la dernière réponse de l'accueil
     * (pendant quelques jours).
     */
    public function request(int $personId): ?EntitlementPauseRequest
    {
        $last = EntitlementPauseRequest::query()->withoutGlobalScope('branch')
            ->where('person_id', $personId)
            ->whereNull('withdrawn_at')
            ->latest('id')
            ->first();
        if ($last === null) {
            return null;
        }

        return $last->isPending() || ($last->decided_at !== null && $last->decided_at->gt(CarbonImmutable::now()->subDays(self::ANSWER_DAYS))) ? $last : null;
    }

    /**
     * Les jours où une pause peut commencer, chacun avec l'abonnement où elle se place : demain,
     * puis les lundis suivants, tant qu'un abonnement déjà payé (qui permet la pause) les couvre ;
     * pas un jour déjà en pause.
     *
     * @param  Collection<int, Entitlement>  $rights
     * @return array<string, Entitlement> date Y-m-d => abonnement
     */
    public function starts(Collection $rights): array
    {
        $shown = $this->membership($rights);
        if ($shown === null || $shown['state'] === 'ended') {
            return [];
        }
        $chain = [$shown['right'], ...$shown['next']];
        $day = $shown['today']->addDay();
        $starts = [];
        for ($i = 0; $i < 120 && count($starts) < self::STARTS; $i++, $day = $day->addDay()) {
            if ($i > 0 && ! $day->isMonday()) {
                continue;
            }
            $right = null;
            foreach ($chain as $candidate) {
                $ends = $candidate->endsOn();
                if ($ends !== null && $day->betweenIncluded($candidate->starts_on, $ends)) {
                    $right = $candidate;
                    break;
                }
            }
            if ($right === null) {
                break;
            }
            // Un jour déjà en pause n'est pas proposé.
            if ($right->isPausable() && $right->pauseOn($day) === null) {
                $starts[$day->toDateString()] = $right;
            }
        }

        return $starts;
    }

    public function rules(Entitlement $right): PauseRules
    {
        return $this->rules->pause($right->branch_id);
    }

    /**
     * Ce que la pause demandée changerait, ou pourquoi elle n'est pas possible.
     *
     * @param  Collection<int, Entitlement>  $rights
     * @return array{refusal: string|null, back: CarbonImmutable, oldEnd: CarbonImmutable|null, newEnd: CarbonImmutable|null, shifted: list<array{name: string, from: CarbonImmutable, to: CarbonImmutable|null}>}
     */
    public function outcome(Collection $rights, Entitlement $right, CarbonImmutable $start, int $days): array
    {
        $refusal = $this->pause->refusal($right, $start, $days);
        $preview = $this->preview->for($rights, $right, $start, $days, fn (int $id): CarbonImmutable => $this->today->handle($id));

        return ['refusal' => $refusal?->getMessage(), ...$preview];
    }

    /**
     * Les abonnements déjà payés qui suivent, chacun commençant le lendemain du précédent.
     *
     * @param  Collection<int, Entitlement>  $rights
     * @return list<Entitlement>
     */
    private function chain(Collection $rights, Entitlement $right): array
    {
        $next = [];
        $seen = [$right->id];
        $end = $right->endsOn();
        while ($end !== null && count($next) < 6) {
            $following = $rights->first(fn (Entitlement $e): bool => $e->kind === OfferKind::Membership
                && ! in_array($e->id, $seen, true) && $e->starts_on->equalTo($end->addDay()));
            if ($following === null) {
                break;
            }
            $next[] = $following;
            $seen[] = $following->id;
            $end = $following->endsOn();
        }

        return $next;
    }
}
