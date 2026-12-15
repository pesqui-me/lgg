<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Data\TransferInput;
use App\Modules\Entitlements\Data\TransferPlan;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Enums\TransferReason;
use App\Modules\Entitlements\Events\EntitlementTransferred;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\BranchClosure;
use App\Modules\Entitlements\Models\BranchClosureRight;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementGift;
use App\Modules\Entitlements\Models\EntitlementPauseRequest;
use App\Modules\Entitlements\Models\EntitlementTransfer;
use App\Modules\Entitlements\Queries\ClosurePlan;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Transférer un abonnement ou un carnet, par la direction : à une autre personne (cadeau,
 * déménagement d'un proche…), ou dans une autre salle pour la même personne. L'argent ne bouge
 * pas : la vente reste à l'acheteur, des frais éventuels passent par une vente.
 *
 * Commencé avant aujourd'hui, l'abonnement s'arrête hier et un nouveau reprend dès aujourd'hui
 * les jours qui restaient ; pas encore commencé, il s'annule et le nouveau garde ses dates. Si la
 * personne qui le reçoit est déjà couverte, le nouveau s'enchaîne « à la suite ». Les jours d'une
 * fermeture à venir de la salle de départ ne suivent pas : la salle d'arrivée rend les siens.
 *
 * Pas pendant une pause (en cours ou prévue), ni avec une demande en attente, ni quand un autre
 * abonnement est déjà payé après celui-ci (on transfère d'abord le dernier).
 */
final readonly class TransferEntitlement
{
    public function __construct(
        private BranchToday $today,
        private Clients $clients,
        private Branches $branches,
        private ExtendEntitlement $extend,
        private ApplyClosuresToRight $closures,
        private StaffDirectory $staff,
        private BranchContext $context,
    ) {}

    /**
     * Ce que ferait le transfert, ou pourquoi il est impossible. Sans personne choisie, seules les
     * règles de l'abonnement lui-même sont vérifiées.
     */
    public function plan(Entitlement $right, ?int $toPersonId, int $toBranchId): TransferPlan
    {
        // Deux salles en jeu : la direction peut travailler dans l'une, on lit et on écrit dans les deux.
        return $this->context->consolidated(fn (): TransferPlan => $this->planFor($right, $toPersonId, $toBranchId));
    }

    private function planFor(Entitlement $right, ?int $toPersonId, int $toBranchId): TransferPlan
    {
        $right->loadMissing(['pauses', 'closureRights.closure']);
        $today = $this->today->handle($right->branch_id);
        $whole = $right->starts_on->gte($today);
        $start = $whole ? $right->starts_on : $today;
        $ends = $right->endsOn();
        $refusal = $this->refusal($right, $today, $toPersonId, $toBranchId);

        if ($right->kind === OfferKind::Pass) {
            return new TransferPlan(
                $whole ? TransferPlan::WHOLE : TransferPlan::CUT,
                $refusal,
                $start,
                $ends,
                null,
                (int) $right->sessionsLeft(),
                oldEnd: $whole ? null : $today->subDay(),
            );
        }

        // Les jours d'une fermeture pas encore finie de la salle de départ : la salle d'arrivée rend les siens.
        $dropped = (int) $right->closureRights
            ->filter(fn (BranchClosureRight $given): bool => $given->closure->ends_on->gte($today))
            ->sum('days');
        $days = $ends === null ? null : max(1, (int) $start->diffInDays($ends) + 1 - $dropped);

        $follows = false;
        if ($toPersonId !== null) {
            $covered = $this->coveredUntil($toPersonId, $right->id, $start);
            if ($covered !== null) {
                $start = $covered->addDay();
                $follows = true;
            }
        }

        $end = $days === null ? null : $start->addDays($days - 1);
        $closureDays = 0;
        if ($end !== null) {
            foreach ($this->branchClosures($toBranchId, $start) as $closure) {
                $gained = ClosurePlan::closedDays($start, $end, [], $closure->starts_on, $closure->ends_on);
                $end = $end->addDays($gained);
                $closureDays += $gained;
            }
        }

        return new TransferPlan(
            $whole ? TransferPlan::WHOLE : TransferPlan::CUT,
            $refusal,
            $start,
            $end,
            $days,
            null,
            $dropped,
            $closureDays,
            $follows,
            $whole ? null : $today->subDay(),
        );
    }

    /**
     * @return Entitlement le nouveau droit, chez la personne qui le reçoit
     *
     * @throws EntitlementRefused
     */
    public function handle(Entitlement $right, TransferInput $input, ?int $by = null): Entitlement
    {
        return $this->context->consolidated(fn (): Entitlement => $this->transfer($right, $input, $by));
    }

    private function transfer(Entitlement $right, TransferInput $input, ?int $by): Entitlement
    {
        $detail = trim($input->detail);
        if ($input->reason === TransferReason::Other && mb_strlen($detail) < 3) {
            throw EntitlementRefused::because('transfer_detail');
        }

        /** @var array{0: Entitlement, 1: EntitlementTransfer, 2: Entitlement} $result */
        $result = DB::transaction(function () use ($right, $input, $detail, $by): array {
            /** @var Entitlement $locked */
            $locked = Entitlement::query()->withoutGlobalScope('branch')->lockForUpdate()->findOrFail($right->id);
            $locked->load(['pauses', 'closureRights.closure']);
            $plan = $this->plan($locked, $input->toPersonId, $input->toBranchId);
            if ($plan->refusal !== null) {
                throw $plan->refusal;
            }
            $today = $this->today->handle($locked->branch_id);
            $isPass = $locked->kind === OfferKind::Pass;

            $new = Entitlement::query()->create([
                'person_id' => $input->toPersonId,
                'branch_id' => $input->toBranchId,
                'offer_id' => $locked->offer_id,
                'offer_code' => $locked->offer_code,
                'offer_name' => $locked->offer_name,
                'kind' => $locked->kind,
                'starts_on' => $plan->startsOn->toDateString(),
                'base_ends_on' => match (true) {
                    $isPass => $plan->endsOn?->toDateString(),
                    $plan->days === null => null,
                    default => $plan->startsOn->addDays($plan->days - 1)->toDateString(),
                },
                'sessions_total' => $isPass ? $plan->sessions : $locked->sessions_total,
                'all_branches' => $locked->all_branches,
                'pausable' => $locked->pausable,
                'source' => EntitlementSource::Transfer,
                'source_ref' => $locked->public_id,
                'created_by' => $by,
            ]);
            $transfer = EntitlementTransfer::query()->create([
                'branch_id' => $locked->branch_id,
                'from_entitlement_id' => $locked->id,
                'to_entitlement_id' => $new->id,
                'from_person_id' => $locked->person_id,
                'to_person_id' => $input->toPersonId,
                'to_branch_id' => $input->toBranchId,
                'days' => $isPass ? null : $plan->days,
                'sessions' => $isPass ? $plan->sessions : null,
                'reason' => $input->reason,
                'detail' => $detail === '' ? null : mb_substr($detail, 0, 255),
                'created_by' => $by,
            ]);
            $data = ['transfer' => $transfer->public_id] + ($isPass ? ['sessions' => (int) $plan->sessions] : ['moved' => (int) $plan->days]);
            EntitlementEvent::query()->create([
                'entitlement_id' => $new->id,
                'type' => 'transferred_in',
                'data' => $data + ['starts_on' => $plan->startsOn->toDateString()],
                'created_by' => $by,
            ]);

            $this->close($locked, $plan, $today, $input->reason, $data, $by);
            // Une fermeture de la salle d'arrivée qu'il couvre : il gagne les mêmes jours que les autres.
            $this->closures->handle($new, $by);

            return [$new->refresh(), $transfer, $locked];
        });
        [$new, $transfer, $old] = $result;
        $this->notify($old, $new, $transfer, $by);

        return $new;
    }

    /** Pourquoi ce transfert est impossible ; null s'il est permis. */
    public function refusal(Entitlement $right, CarbonImmutable $today, ?int $toPersonId, int $toBranchId): ?EntitlementRefused
    {
        if (! in_array($right->kind, [OfferKind::Membership, OfferKind::Pass], true)
            || $right->cancelled_at !== null
            || ! in_array($right->statusOn($today), [EntitlementStatus::Active, EntitlementStatus::Paused, EntitlementStatus::Scheduled], true)) {
            return EntitlementRefused::because('transfer_unavailable');
        }
        if ($right->kind === OfferKind::Pass && (int) $right->sessionsLeft() < 1) {
            return EntitlementRefused::because('transfer_empty');
        }
        if ($right->pauses->contains(fn ($p): bool => $p->ends_on->gte($today))) {
            return EntitlementRefused::because('transfer_paused');
        }
        $pending = EntitlementPauseRequest::query()->withoutGlobalScope('branch')->pending()->where('entitlement_id', $right->id)->exists()
            || EntitlementGift::query()->withoutGlobalScope('branch')->pending()->where('entitlement_id', $right->id)->exists();
        if ($pending) {
            return EntitlementRefused::because('transfer_pending');
        }
        if ($right->kind === OfferKind::Membership) {
            $later = Entitlement::query()->withoutGlobalScope('branch')
                ->where('person_id', $right->person_id)
                ->where('id', '!=', $right->id)
                ->where('kind', OfferKind::Membership->value)
                ->whereNull('cancelled_at')
                ->whereDate('starts_on', '>', $right->starts_on->toDateString())
                ->whereDate('starts_on', '>', $today->toDateString())
                ->orderBy('starts_on')
                ->first();
            if ($later !== null) {
                return EntitlementRefused::because('transfer_later', ['offer' => $later->offer_name]);
            }
        }
        if (! $this->branches->exists($toBranchId)) {
            return EntitlementRefused::because('transfer_branch');
        }
        if ($toPersonId === null) {
            return null;
        }
        if ($this->clients->findById($toPersonId)?->id !== $toPersonId) {
            return EntitlementRefused::because('unknown_client');
        }
        if ($toPersonId === $right->person_id && $toBranchId === $right->branch_id) {
            return EntitlementRefused::because('transfer_same');
        }

        return null;
    }

    /**
     * L'ancien droit : arrêté hier s'il a commencé, annulé sinon. Ce qui le suivait « à la suite »
     * ne bouge pas (il n'y en a pas : le transfert l'a refusé).
     *
     * @param  array<string, int|string>  $data
     */
    private function close(Entitlement $right, TransferPlan $plan, CarbonImmutable $today, TransferReason $reason, array $data, ?int $by): void
    {
        if ($plan->mode === TransferPlan::WHOLE) {
            $right->forceFill([
                'cancelled_at' => CarbonImmutable::now(),
                'cancel_reason' => Translate::text('entitlements::entitlements.transfer.cancel_reason', ['reason' => $reason->label()]),
                'cancelled_by' => $by,
            ])->save();
            EntitlementEvent::query()->create([
                'entitlement_id' => $right->id,
                'type' => 'transferred_out',
                'data' => $data + ['whole' => 1],
                'created_by' => $by,
            ]);

            return;
        }
        $ends = $right->endsOn();
        if ($ends !== null) {
            $this->extend->handle($right, -((int) $today->diffInDays($ends) + 1), 'transferred_out', $data, $by);

            return;
        }
        // Un carnet sans date limite : il s'arrête hier.
        $right->base_ends_on = $today->subDay();
        $right->save();
        EntitlementEvent::query()->create([
            'entitlement_id' => $right->id,
            'type' => 'transferred_out',
            'data' => $data + ['to' => $today->subDay()->toDateString()],
            'created_by' => $by,
        ]);
    }

    /**
     * Le dernier jour couvert par les abonnements que la personne a déjà, en cours ou à venir, s'il
     * touche ou dépasse ce début (sans compter l'abonnement transféré).
     */
    private function coveredUntil(int $personId, int $exceptId, CarbonImmutable $start): ?CarbonImmutable
    {
        $last = null;
        $others = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')
            ->where('person_id', $personId)
            ->where('id', '!=', $exceptId)
            ->where('kind', OfferKind::Membership->value)
            ->whereNull('cancelled_at')
            ->get();
        foreach ($others as $other) {
            $ends = $other->endsOn();
            if ($ends !== null && $ends->gte($start) && ($last === null || $ends->gt($last))) {
                $last = $ends;
            }
        }

        return $last;
    }

    /**
     * @return iterable<BranchClosure>
     */
    private function branchClosures(int $branchId, CarbonImmutable $from): iterable
    {
        return BranchClosure::query()->withoutGlobalScope('branch')->active()
            ->where('branch_id', $branchId)
            ->whereDate('ends_on', '>=', $from->toDateString())
            ->orderBy('starts_on')
            ->get();
    }

    /** La salle qui reçoit l'abonnement le sait (accueil et gérant, par défaut). */
    private function notify(Entitlement $old, Entitlement $new, EntitlementTransfer $transfer, ?int $by): void
    {
        $people = $this->clients->findMany(array_values(array_unique([$old->person_id, $new->person_id])));
        $to = $people[$new->person_id] ?? null;
        $from = $people[$old->person_id] ?? null;
        $names = $this->branches->names([$old->branch_id, $new->branch_id]);
        $locale = (string) config('app.locale');
        $day = fn (?CarbonImmutable $d): string => $d === null ? '' : $d->settings(['locale' => $locale])->isoFormat('D MMM');
        $ends = $new->endsOn();
        $what = $transfer->sessions !== null
            ? trans_choice('entitlements::entitlements.transfer.notify_sessions'.($ends === null ? '_open' : ''), $transfer->sessions, ['count' => $transfer->sessions, 'date' => $day($ends)])
            : ($ends === null
                ? Translate::text('entitlements::entitlements.transfer.notify_open', ['from' => $day($new->starts_on)])
                : Translate::text('entitlements::entitlements.transfer.notify_days', ['from' => $day($new->starts_on), 'to' => $day($ends)]));
        $origin = $old->person_id === $new->person_id
            ? Translate::text('entitlements::entitlements.transfer.notify_moved', ['branch' => $names[$old->branch_id] ?? ''])
            : Translate::text('entitlements::entitlements.transfer.notify_from', ['name' => $from->name ?? '', 'branch' => $names[$old->branch_id] ?? '']);

        EntitlementTransferred::dispatch(
            $new->branch_id,
            $to->name ?? '',
            $new->offer_name,
            $what,
            $origin,
            $transfer->reason->label(),
            $by === null ? '' : ($this->staff->names([$by])[$by] ?? ''),
            $to === null ? '' : route('clients.show', $to->publicId, false),
        );
    }
}
