<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Actions\BlockAccess;
use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\GiftDays;
use App\Modules\Entitlements\Actions\LiftAccessBlock;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\RequestGiftDays;
use App\Modules\Entitlements\Actions\ResumeEntitlement;
use App\Modules\Entitlements\Actions\StartEntitlementToday;
use App\Modules\Entitlements\Enums\BlockReason;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Enums\GiftReason;
use App\Modules\Entitlements\Enums\PauseReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\AccessBlock;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Entitlements\Models\EntitlementGift;
use App\Modules\Entitlements\Models\EntitlementTransfer;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Entitlements\Queries\ClientTimeline;
use App\Modules\Entitlements\Queries\GiftAllowance;
use App\Modules\Entitlements\Queries\PausePreview;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Branding;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\EntrySource;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Panneau « Abonnements » de la fiche client : la frise (avant, en cours, en pause, déjà payé,
 * venues), le détail de l'abonnement choisi et ses gestes (pause, reprise, commencer aujourd'hui,
 * jours offerts, annulation), les carnets et leurs séances, puis l'historique. Le bouton
 * « Entrée » note une venue sans carte, comme un scan. Les gestes ne portent que sur les droits
 * de la succursale choisie (scope de succursale). Un abonnement offert en entier passe par la
 * caisse (vente à 0 F, direction) : il n'y a plus de droit sans vente.
 */
final class ClientEntitlements extends Component
{
    #[Locked]
    public int $personId;

    /** L'abonnement ou le carnet montré sous la frise ; vide = celui en cours. */
    public string $selected = '';

    /** Droit sur lequel une action est ouverte (pause, annulation, début avancé). */
    public ?string $openId = null;

    public string $openAction = '';

    /** Tiroir « Mettre en pause » : à partir de quand (today, tomorrow, date), motif, durée. */
    public string $pauseFrom = 'today';

    public string $pauseStart = '';

    public string $pauseWhy = 'travel';

    public string $pauseDays = '';

    public string $reason = '';

    /** Tiroir « Offrir des jours » : combien, pourquoi, et une précision (obligatoire pour « Autre »). */
    public string $giftDays = '3';

    public string $giftWhy = 'breakdown';

    public string $giftDetail = '';

    /** Après des jours offerts : la phrase à montrer, et le lien WhatsApp pour prévenir le client. */
    #[Locked]
    public string $done = '';

    #[Locked]
    public ?string $doneLink = null;

    public string $error = '';

    /** Après un transfert : la fiche de la personne qui a reçu l'abonnement. */
    public ?string $doneOpen = null;

    /** « Bloquer l'accès » ouvert : les motifs s'affichent sous les gestes. */
    public bool $blockAsk = false;

    /** L'entrée que le bouton « Entrée » vient de noter, pour l'annuler dans les 15 minutes. */
    public ?string $lastEntry = null;

    public function mount(int $personId): void
    {
        abort_unless(Gate::allows('entitlements.view'), 403);
        $this->personId = $personId;
    }

    /** Une pause demandée depuis le téléphone (ou des jours demandés à la direction) a sa réponse. */
    #[On('pause-request-answered')]
    #[On('gift-request-answered')]
    public function refreshAfterRequest(): void {}

    /** Le tiroir « Transférer » a fini : la phrase, et le lien vers la fiche qui l'a reçu. */
    #[On('entitlement-transferred')]
    public function transferred(string $text, ?string $link = null): void
    {
        $this->close();
        $this->error = '';
        $this->done = $text;
        $this->doneLink = null;
        $this->doneOpen = $link;
    }

    public function open(string $publicId, string $action, BranchToday $today, BranchRules $rules): void
    {
        $this->resetErrorBag();
        $this->error = '';
        $this->openId = $publicId;
        $this->openAction = $action;
        $this->reason = '';
        $entitlement = $this->find($publicId);
        $day = $today->handle($entitlement->branch_id);
        // Un abonnement déjà payé, pas encore commencé : la pause part au plus tôt de son début.
        $this->pauseFrom = $entitlement->starts_on->gt($day) ? 'date' : 'today';
        $this->pauseStart = ($entitlement->starts_on->gt($day) ? $entitlement->starts_on : $day)->toDateString();
        $this->pauseWhy = PauseReason::Travel->value;
        $lengths = $rules->pause($entitlement->branch_id)->lengths();
        $this->pauseDays = (string) (in_array(14, $lengths, true) ? 14 : $lengths[0]);
        $this->giftDays = '3';
        $this->giftWhy = GiftReason::Breakdown->value;
        $this->giftDetail = '';
        $this->done = '';
        $this->doneLink = null;
    }

    public function select(string $publicId): void
    {
        $this->selected = $publicId;
        $this->close();
        $this->error = '';
    }

    /**
     * « Commencer aujourd'hui » : la prévente démarre maintenant. Si un autre abonnement court
     * encore, l'accueil voit d'abord les jours perdus et confirme.
     */
    public function startToday(string $publicId, StartEntitlementToday $start, bool $confirm = false): void
    {
        abort_unless(Gate::allows('entitlements.pause'), 403);
        $entitlement = $this->find($publicId);
        if (! $confirm && $start->lostDays($entitlement) > 0) {
            $this->openId = $publicId;
            $this->openAction = 'start';
            $this->error = '';

            return;
        }
        $this->attempt(fn () => $start->handle($entitlement, $confirm, $this->actorId()));
    }

    /** « Entrée » sans carte : même règle qu'au scan (abonnement d'abord, sinon une séance de carnet). */
    public function enter(ClientEntries $entries, BranchContext $context): void
    {
        abort_unless(Gate::allows('entitlements.enter') && $context->id() !== null, 403);
        $this->error = '';
        $this->close();
        try {
            $this->lastEntry = $entries->enter($this->personId, (int) $context->id(), EntrySource::Desk, $this->actorId())->id;
        } catch (DomainException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->changed();
    }

    /**
     * Annule une entrée : seul dans les 15 minutes ; après, le gérant rend la séance avec un motif
     * (le formulaire s'ouvre d'abord).
     */
    public function undoEntry(string $entryId, ClientEntries $entries): void
    {
        $entry = $entries->find($entryId);
        abort_if($entry === null || $entry->personId !== $this->personId, 404);
        $late = ! $entry->undoable();
        abort_unless(Gate::allows($late ? 'entitlements.undo_entry' : 'entitlements.enter'), 403);
        if ($late && ($this->openAction !== 'undo' || $this->openId !== $entryId)) {
            $this->openId = $entryId;
            $this->openAction = 'undo';
            $this->reason = '';
            $this->error = '';

            return;
        }
        if ($late) {
            $this->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);
        }
        $this->error = '';
        try {
            $entries->undo($entryId, $this->actorId(), $late ? $this->reason : null);
        } catch (DomainException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->close();
        $this->changed();
    }

    public function close(): void
    {
        $this->openId = null;
        $this->openAction = '';
    }

    public function pause(PauseEntitlement $pause, BranchToday $today, BranchRules $rules, Clients $clients): void
    {
        abort_unless(Gate::allows('entitlements.pause'), 403);
        $this->validate([
            'pauseFrom' => ['required', 'in:today,tomorrow,date'],
            'pauseStart' => ['required_if:pauseFrom,date', 'nullable', 'date'],
            'pauseWhy' => ['required', 'in:'.implode(',', array_column(PauseReason::cases(), 'value'))],
            'pauseDays' => ['required', 'integer', 'min:1', 'max:365'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $entitlement = $this->find((string) $this->openId);
        $start = $this->pauseStartFor($entitlement, $today);
        $medical = $this->medicalFor($entitlement, $start, $rules, $clients) !== null;
        $this->attempt(fn () => $pause->handle($entitlement, $start, (int) $this->pauseDays, $this->reason, $this->actorId(), PauseReason::from($this->pauseWhy), $medical));
    }

    public function resume(string $publicId, ResumeEntitlement $resume): void
    {
        abort_unless(Gate::allows('entitlements.pause'), 403);
        $entitlement = $this->find($publicId);
        $this->attempt(fn () => $resume->handle($entitlement, $this->actorId()));
    }

    /**
     * « Offrir des jours » : dans la limite du mois pour le gérant, sans limite pour la direction.
     * Ensuite, la nouvelle fin s'affiche avec le message WhatsApp prêt pour prévenir le client.
     */
    public function gift(GiftDays $gift, Clients $clients, Branding $branding): void
    {
        abort_unless(Gate::allows('entitlements.gift'), 403);
        $this->validateGift();
        $right = $this->find((string) $this->openId);
        $days = (int) $this->giftDays;
        $this->attempt(fn () => $gift->handle($right, $days, GiftReason::from($this->giftWhy), $this->giftDetail, $this->actorId(), Gate::allows('entitlements.gift_any')));
        if ($this->error !== '') {
            return;
        }
        $right->refresh();
        $end = $right->endsOn();
        $day = fn (CarbonImmutable $d): string => $d->settings(['locale' => app()->getLocale()])->isoFormat('ddd D MMM');
        // À l'écran, la date ne se coupe pas en fin de ligne ; dans le message WhatsApp, espaces simples.
        $this->done = self::oneDot(trans_choice('entitlements::entitlements.gift.done', $days, ['count' => $days, 'offer' => $right->offer_name, 'date' => $end === null ? '' : str_replace(' ', "\u{00A0}", $day($end))]));
        $first = $clients->findById($this->personId)->firstName ?? '';
        $this->doneLink = $end === null ? null : $clients->whatsApp($this->personId, self::oneDot(trans_choice('entitlements::entitlements.gift.wa', $days, [
            'count' => $days, 'name' => $first, 'offer' => $right->offer_name, 'date' => $day($end), 'club' => $branding->current()->name,
        ])));
    }

    /** Au-delà de la limite du mois : la demande part à la direction, rien ne bouge encore. */
    public function askDirection(RequestGiftDays $request): void
    {
        abort_unless(Gate::allows('entitlements.gift'), 403);
        $this->validateGift();
        $right = $this->find((string) $this->openId);
        $by = $this->actorId();
        abort_if($by === null, 403);
        $this->attempt(fn () => $request->handle($right, (int) $this->giftDays, GiftReason::from($this->giftWhy), $this->giftDetail, $by));
        if ($this->error === '') {
            $this->dispatch('gift-requested');
        }
    }

    public function toggleBlock(): void
    {
        abort_unless(Gate::allows('entitlements.block'), 403);
        $this->blockAsk = ! $this->blockAsk;
    }

    /** Un motif choisi bloque tout de suite : le scan refuse et affiche le motif. */
    public function block(string $reason, BlockAccess $block, BranchContext $context): void
    {
        abort_unless(Gate::allows('entitlements.block'), 403);
        $why = BlockReason::tryFrom($reason);
        abort_if($why === null, 422);
        $branchId = $context->id() ?? Entitlement::query()->withoutGlobalScope('branch')->where('person_id', $this->personId)->latest('id')->value('branch_id');
        abort_unless(is_int($branchId), 422);
        $this->attempt(fn () => $block->handle($this->personId, $branchId, $why, $this->actorId()));
        if ($this->error === '') {
            $this->blockAsk = false;
        }
    }

    public function unblock(LiftAccessBlock $lift): void
    {
        abort_unless(Gate::allows('entitlements.block'), 403);
        $current = AccessBlock::activeFor($this->personId);
        if ($current === null) {
            return;
        }
        $this->attempt(fn () => $lift->handle($current, $this->actorId()));
    }

    public function dismissDone(): void
    {
        $this->done = '';
        $this->doneLink = null;
        $this->doneOpen = null;
    }

    public function cancel(CancelEntitlement $cancel): void
    {
        abort_unless(Gate::allows('entitlements.cancel'), 403);
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $entitlement = $this->find((string) $this->openId);
        $this->attempt(fn () => $cancel->handle($entitlement, $this->reason, $this->actorId()));
    }

    public function render(Branches $branches, BranchContext $context, ClientTimeline $timeline, StartEntitlementToday $start, ClientEntries $entries, BranchRules $rules, PauseEntitlement $pause, PausePreview $preview, Clients $clients, GiftDays $gift, GiftAllowance $allowance, StaffDirectory $staff): View
    {
        $blocked = AccessBlock::activeFor($this->personId);
        $list = Entitlement::withSessionsUsed(Entitlement::query()->withoutGlobalScope('branch'))
            ->with(['pauses', 'gifts', 'closureRights', 'transferOut', 'transferIn', 'entries' => fn ($q) => $q->orderByDesc('entered_at')->orderByDesc('id')])
            ->where('person_id', $this->personId)
            ->orderByDesc('starts_on')->orderByDesc('id')
            ->get();
        $today = app(BranchToday::class);
        $todayFor = fn (int $id): CarbonImmutable => $today->handle($id);
        $zones = [];
        $local = function (EntitlementEntry $entry) use ($branches, &$zones): CarbonImmutable {
            $zones[$entry->branch_id] ??= $branches->timezone($entry->branch_id) ?? (string) config('app.timezone');

            return $entry->entered_at->setTimezone($zones[$entry->branch_id]);
        };
        $visits = $list->flatMap(fn (Entitlement $e) => $e->entries)
            ->filter(fn (EntitlementEntry $entry): bool => ! $entry->isUndone())
            ->map(fn (EntitlementEntry $entry): CarbonImmutable => CarbonImmutable::parse($local($entry)->toDateString()))
            ->all();
        $visits = array_values($visits);
        $locale = app()->getLocale();
        $frise = $timeline->for($list, $todayFor, $locale, $visits);
        $here = $context->id();
        $canEnter = $here !== null && Gate::allows('entitlements.enter');
        $chosen = $list->firstWhere('public_id', $this->selected)
            ?? $list->firstWhere('public_id', $frise['current'] ?? '')
            ?? $list->first(fn (Entitlement $e): bool => $e->kind === OfferKind::Pass && $e->cancelled_at === null && $e->statusOn($todayFor($e->branch_id)) !== EntitlementStatus::Expired)
            ?? $list->first(fn (Entitlement $e): bool => $e->cancelled_at === null && $e->kind !== OfferKind::Single);

        return view('entitlements::livewire.client', [
            'entitlements' => $list,
            'frise' => $frise,
            'chosen' => $chosen,
            'next' => $chosen !== null ? $this->following($list, $chosen) : null,
            'lostIfStart' => $chosen !== null && $this->openAction === 'start' && $this->openId === $chosen->public_id ? $start->lostDays($chosen) : 0,
            'todayFor' => $todayFor,
            'branches' => $branches->names(),
            'currentBranch' => $context->id(),
            'blocked' => $blocked === null ? null : $this->blockLine($blocked, $branches, $staff),
            'canBlock' => Gate::allows('entitlements.block'),
            'blockReasons' => BlockReason::cases(),
            'firstName' => $clients->findById($this->personId)->firstName ?? '',
            'canGift' => Gate::allows('entitlements.gift'),
            'canPause' => Gate::allows('entitlements.pause'),
            'canCancel' => Gate::allows('entitlements.cancel'),
            'canTransfer' => Gate::allows('entitlements.transfer'),
            'transfers' => $this->transferLines($list, $clients, $branches),
            'locale' => app()->getLocale(),
            'canEnter' => $canEnter,
            'enterable' => $canEnter && $blocked === null && $list->contains(fn (Entitlement $e): bool => $e->cancelled_at === null
                && ($e->branch_id === $here || $e->all_branches)
                && $e->statusOn($todayFor($e->branch_id)) === EntitlementStatus::Active
                && (! $e->countsSessions() || (int) $e->sessionsLeft() > 0)),
            'canUndoLate' => Gate::allows('entitlements.undo_entry'),
            'last' => $this->lastEntry === null ? null : $entries->find($this->lastEntry),
            'local' => $local,
            'zone' => $here === null ? (string) config('app.timezone') : ($branches->timezone($here) ?? (string) config('app.timezone')),
            'drawer' => $this->drawer($list, $todayFor, $today, $rules, $pause, $preview, $clients),
            'giftDrawer' => $this->giftDrawer($list, $todayFor, $gift, $allowance, $preview),
            'reasons' => PauseReason::cases(),
            'giftReasons' => GiftReason::cases(),
        ]);
    }

    /**
     * Le tiroir « Offrir des jours » : la limite du mois (ce qui est déjà offert), ce que les jours
     * changeraient, ou pourquoi c'est impossible. Au-delà de la limite, le gérant demande à la
     * direction ; la direction n'a pas de limite.
     *
     * @param  Collection<int, Entitlement>  $list
     * @param  callable(int): CarbonImmutable  $todayFor
     * @return array<string, mixed>|null
     */
    private function giftDrawer(Collection $list, callable $todayFor, GiftDays $gift, GiftAllowance $allowance, PausePreview $preview): ?array
    {
        $right = $this->openAction === 'gift' ? $list->firstWhere('public_id', $this->openId) : null;
        if (! $right instanceof Entitlement) {
            return null;
        }
        $days = (int) $this->giftDays;
        $unlimited = Gate::allows('entitlements.gift_any');
        $refusal = $gift->rightRefusal($right, $days);
        $room = $allowance->for($right);
        $over = ! $unlimited && $refusal === null && $room['max'] < $room['given'] + $days;

        return [
            'right' => $right,
            'days' => $days,
            'room' => $room,
            'unlimited' => $unlimited,
            'over' => $over,
            'refusal' => $refusal?->getMessage(),
            'needsDetail' => $this->giftWhy === GiftReason::Other->value,
            'preview' => $refusal !== null || $days < 1 ? null : $preview->for($list, $right, $todayFor($right->branch_id), $days, $todayFor),
            'branch' => $this->branchName($right->branch_id),
            'pending' => EntitlementGift::query()->withoutGlobalScope('branch')->pending()->where('person_id', $this->personId)->exists(),
        ];
    }

    private function validateGift(): void
    {
        $this->validate([
            'giftDays' => ['required', 'integer', 'min:1', 'max:'.GiftDays::MAX_DAYS],
            'giftWhy' => ['required', 'in:'.implode(',', array_column(GiftReason::cases(), 'value'))],
            'giftDetail' => [$this->giftWhy === GiftReason::Other->value ? 'required' : 'nullable', 'string', 'min:3', 'max:255'],
        ], attributes: [
            'giftDays' => Translate::text('entitlements::entitlements.gift.days'),
            'giftDetail' => Translate::text('entitlements::entitlements.gift.detail'),
        ]);
    }

    /** Une date abrégée en fin de phrase (« 4 janv. ») garde un seul point. */
    private static function oneDot(string $text): string
    {
        return preg_replace('/(?<=\p{L})\.\./u', '.', $text) ?? $text;
    }

    /**
     * Le tiroir « Mettre en pause » : règles de la succursale, durées proposées, exception
     * médicale, et ce que la pause changerait, ou pourquoi elle n'est pas possible.
     *
     * @param  Collection<int, Entitlement>  $list
     * @param  callable(int): CarbonImmutable  $todayFor
     * @return array<string, mixed>|null
     */
    private function drawer(Collection $list, callable $todayFor, BranchToday $today, BranchRules $rules, PauseEntitlement $pause, PausePreview $preview, Clients $clients): ?array
    {
        $right = $this->openAction === 'pause' ? $list->firstWhere('public_id', $this->openId) : null;
        if (! $right instanceof Entitlement) {
            return null;
        }
        $branchRules = $rules->pause($right->branch_id);
        $start = $this->pauseStartFor($right, $today);
        $certificate = $this->pauseWhy === PauseReason::Health->value && $branchRules->medical
            ? $clients->medicalCertificate($this->personId, $start) : null;
        $medical = $this->medicalFor($right, $start, $rules, $clients) !== null;
        $days = (int) $this->pauseDays;
        $refusal = $days < 1 ? null : $pause->refusal($right, $start, $days, $medical);

        return [
            'right' => $right,
            'rules' => $branchRules,
            'lengths' => $branchRules->lengths($medical),
            'start' => $start,
            'today' => $today->handle($right->branch_id),
            'medical' => $medical,
            'certificate' => $certificate,
            'canException' => Gate::allows('entitlements.pause_exception'),
            'days' => $days,
            'refusal' => $refusal?->getMessage(),
            'preview' => $days < 1 || $refusal !== null ? null : $preview->for($list, $right, $start, $days, $todayFor),
            'branch' => $this->branchName($right->branch_id),
        ];
    }

    /**
     * Une ligne par droit transféré ou reçu d'un transfert : à qui, de qui, ou dans quelle salle.
     *
     * @param  Collection<int, Entitlement>  $list
     * @return array<int, string>
     */
    private function transferLines(Collection $list, Clients $clients, Branches $branches): array
    {
        $transfers = $list->flatMap(fn (Entitlement $e): array => array_filter([$e->transferOut, $e->transferIn]));
        if ($transfers->isEmpty()) {
            return [];
        }
        $people = $clients->findMany(array_values(array_unique($transfers->flatMap(fn (EntitlementTransfer $t): array => [$t->from_person_id, $t->to_person_id])->all())));
        $names = $branches->names();
        $lines = [];
        foreach ($list as $e) {
            foreach (['out' => $e->transferOut, 'in' => $e->transferIn] as $way => $t) {
                if (! $t instanceof EntitlementTransfer) {
                    continue;
                }
                $moved = $t->from_person_id === $t->to_person_id;
                $other = $way === 'out' ? $t->to_person_id : $t->from_person_id;
                $lines[$e->id] = self::oneDot(Translate::text('entitlements::entitlements.transfer.line_'.$way.($moved ? '_moved' : ''), [
                    'name' => $people[$other]->name ?? Translate::text('entitlements::entitlements.transfer.someone'),
                    'branch' => $names[$way === 'out' ? $t->to_branch_id : $t->branch_id] ?? '',
                    'date' => str_replace(' ', "\u{00A0}", $t->created_at->settings(['locale' => app()->getLocale()])->isoFormat('D MMM YYYY')),
                    'reason' => $t->reasonText(),
                ]));
            }
        }

        return $lines;
    }

    private function branchName(int $branchId): string
    {
        return app(Branches::class)->names([$branchId])[$branchId] ?? '';
    }

    /**
     * L'abonnement déjà payé qui commence le lendemain de celui-ci (il bougera avec lui).
     *
     * @param  Collection<int, Entitlement>  $list
     */
    private function following(Collection $list, Entitlement $right): ?Entitlement
    {
        $ends = $right->endsOn();
        if ($ends === null || $right->kind !== OfferKind::Membership) {
            return null;
        }

        return $list->first(fn (Entitlement $e): bool => $e->kind === OfferKind::Membership && $e->cancelled_at === null
            && $e->id !== $right->id && $e->starts_on->equalTo($ends->addDay()));
    }

    /** Le premier jour de la pause choisi dans le tiroir. */
    private function pauseStartFor(Entitlement $entitlement, BranchToday $today): CarbonImmutable
    {
        $day = $today->handle($entitlement->branch_id);

        if ($this->pauseFrom === 'tomorrow') {
            return $day->addDay();
        }
        if ($this->pauseFrom !== 'date') {
            return $day;
        }
        // Un champ date vide ou mal formé (saisie en cours) vaut « aujourd'hui », sans erreur.
        $picked = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->pauseStart) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $this->pauseStart) : false;

        return $picked instanceof CarbonImmutable && $picked->format('Y-m-d') === $this->pauseStart ? $picked : $day;
    }

    /**
     * Pause pour maladie ou blessure, accordée comme exception médicale : il faut le réglage de la
     * succursale, un gérant (ou plus) et un certificat valable sur la fiche. Rend le jour d'ajout
     * du certificat, ou null si l'exception ne s'applique pas.
     */
    private function medicalFor(Entitlement $entitlement, CarbonImmutable $start, BranchRules $rules, Clients $clients): ?CarbonImmutable
    {
        if ($this->pauseWhy !== PauseReason::Health->value || ! $rules->pause($entitlement->branch_id)->medical || ! Gate::allows('entitlements.pause_exception')) {
            return null;
        }

        return $clients->medicalCertificate($this->personId, $start);
    }

    private function find(string $publicId): Entitlement
    {
        return Entitlement::query()->with('pauses')->where('person_id', $this->personId)->where('public_id', $publicId)->firstOrFail();
    }

    private function attempt(callable $action): void
    {
        $this->error = '';
        try {
            $action();
            $this->close();
            $this->changed();
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();
        }
    }

    private function changed(): void
    {
        // L'en-tête de la fiche (statut, « Puis … »), le journal et les entrées du jour se redessinent.
        $this->dispatch('client-entitlements-changed');
        $this->dispatch('entry-changed');
    }

    /**
     * Le bandeau d'un accès bloqué : le motif, qui, quand et où.
     *
     * @return array{reason: string, by: string|null, on: string, branch: string}
     */
    private function blockLine(AccessBlock $block, Branches $branches, StaffDirectory $staff): array
    {
        $zone = $branches->timezone($block->branch_id) ?? (string) config('app.timezone');

        return [
            'reason' => $block->reason->label(),
            'by' => $block->blocked_by === null ? null : ($staff->names([$block->blocked_by])[$block->blocked_by] ?? null),
            'on' => str_replace(' ', "\u{00A0}", $block->created_at->setTimezone($zone)->settings(['locale' => app()->getLocale()])->isoFormat('ddd D MMM')),
            'branch' => $branches->names([$block->branch_id])[$block->branch_id] ?? '',
        ];
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
