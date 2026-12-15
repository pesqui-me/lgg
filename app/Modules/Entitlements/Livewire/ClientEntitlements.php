<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\ResumeEntitlement;
use App\Modules\Entitlements\Actions\StartEntitlementToday;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Enums\PauseReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Entitlements\Queries\ClientTimeline;
use App\Modules\Entitlements\Queries\PausePreview;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\EntrySource;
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
 * annulation), les carnets et leurs séances, puis l'historique. Le bouton « Entrée » note une
 * venue sans carte, comme un scan. Les gestes ne portent que sur les droits de la succursale
 * choisie (scope de succursale).
 */
final class ClientEntitlements extends Component
{
    #[Locked]
    public int $personId;

    public string $offer = '';

    public string $branchId = '';

    public string $startsOn = '';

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

    public string $error = '';

    /** L'entrée que le bouton « Entrée » vient de noter, pour l'annuler dans les 15 minutes. */
    public ?string $lastEntry = null;

    public function mount(int $personId, BranchContext $context, Clients $clients): void
    {
        abort_unless(Gate::allows('entitlements.view'), 403);
        $this->personId = $personId;
        // Hors succursale choisie, on propose la succursale d'inscription du client.
        $this->branchId = (string) ($context->id() ?? $clients->findById($personId)->homeBranchId ?? '');
        $this->startsOn = CarbonImmutable::now()->toDateString();
    }

    /** Une pause demandée depuis le téléphone vient d'être acceptée (ou refusée) en tête de fiche. */
    #[On('pause-request-answered')]
    public function refreshAfterRequest(): void {}

    public function grant(GrantEntitlement $grant): void
    {
        abort_unless(Gate::allows('entitlements.grant'), 403);
        $this->validate([
            'offer' => ['required', 'string'],
            'branchId' => ['required', 'integer'],
            'startsOn' => ['required', 'date'],
        ]);
        $this->attempt(fn () => $grant->handle(new GrantInput($this->personId, $this->offer, (int) $this->branchId, CarbonImmutable::parse($this->startsOn)), $this->actorId()));
        if ($this->error === '') {
            $this->offer = '';
        }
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

    public function cancel(CancelEntitlement $cancel): void
    {
        abort_unless(Gate::allows('entitlements.cancel'), 403);
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $entitlement = $this->find((string) $this->openId);
        $this->attempt(fn () => $cancel->handle($entitlement, $this->reason, $this->actorId()));
    }

    public function render(Branches $branches, Offers $offers, BranchContext $context, ClientTimeline $timeline, StartEntitlementToday $start, ClientEntries $entries, BranchRules $rules, PauseEntitlement $pause, PausePreview $preview, Clients $clients): View
    {
        $list = Entitlement::withSessionsUsed(Entitlement::query()->withoutGlobalScope('branch'))
            ->with(['pauses', 'entries' => fn ($q) => $q->orderByDesc('entered_at')->orderByDesc('id')])
            ->where('person_id', $this->personId)
            ->orderByDesc('starts_on')->orderByDesc('id')
            ->get();
        $branchId = $this->branchId === '' ? null : (int) $this->branchId;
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
            'offers' => $branchId !== null ? $offers->forBranch($branchId, app()->getLocale()) : [],
            'currentBranch' => $context->id(),
            'canGrant' => Gate::allows('entitlements.grant'),
            'canPause' => Gate::allows('entitlements.pause'),
            'canCancel' => Gate::allows('entitlements.cancel'),
            'locale' => app()->getLocale(),
            'canEnter' => $canEnter,
            'enterable' => $canEnter && $list->contains(fn (Entitlement $e): bool => $e->cancelled_at === null
                && ($e->branch_id === $here || $e->all_branches)
                && $e->statusOn($todayFor($e->branch_id)) === EntitlementStatus::Active
                && (! $e->countsSessions() || (int) $e->sessionsLeft() > 0)),
            'canUndoLate' => Gate::allows('entitlements.undo_entry'),
            'last' => $this->lastEntry === null ? null : $entries->find($this->lastEntry),
            'local' => $local,
            'zone' => $here === null ? (string) config('app.timezone') : ($branches->timezone($here) ?? (string) config('app.timezone')),
            'drawer' => $this->drawer($list, $todayFor, $today, $rules, $pause, $preview, $clients),
            'reasons' => PauseReason::cases(),
        ]);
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

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
