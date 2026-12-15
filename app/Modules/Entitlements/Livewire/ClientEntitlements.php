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
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Queries\ClientTimeline;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Panneau « Abonnements » de la fiche client : la frise (avant, en cours, en pause, déjà payé),
 * le détail de l'abonnement choisi et ses gestes (pause, reprise, commencer aujourd'hui,
 * annulation), les carnets, puis l'historique. Les gestes ne portent que sur les droits de la
 * succursale choisie (scope de succursale).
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

    public string $pauseStart = '';

    public string $pauseDays = '';

    public string $reason = '';

    public string $error = '';

    public function mount(int $personId, BranchContext $context, Clients $clients): void
    {
        abort_unless(Gate::allows('entitlements.view'), 403);
        $this->personId = $personId;
        // Hors succursale choisie, on propose la succursale d'inscription du client.
        $this->branchId = (string) ($context->id() ?? $clients->findById($personId)->homeBranchId ?? '');
        $this->startsOn = CarbonImmutable::now()->toDateString();
    }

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

    public function open(string $publicId, string $action, BranchToday $today): void
    {
        $this->resetErrorBag();
        $this->error = '';
        $this->openId = $publicId;
        $this->openAction = $action;
        $this->reason = '';
        $this->pauseDays = '';
        $entitlement = $this->find($publicId);
        $this->pauseStart = $today->handle($entitlement->branch_id)->toDateString();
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

    public function close(): void
    {
        $this->openId = null;
        $this->openAction = '';
    }

    public function pause(PauseEntitlement $pause): void
    {
        abort_unless(Gate::allows('entitlements.pause'), 403);
        $this->validate(['pauseStart' => ['required', 'date'], 'pauseDays' => ['required', 'integer', 'min:1', 'max:366']]);
        $entitlement = $this->find((string) $this->openId);
        $this->attempt(fn () => $pause->handle($entitlement, CarbonImmutable::parse($this->pauseStart), (int) $this->pauseDays, $this->reason, $this->actorId()));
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

    public function render(Branches $branches, Offers $offers, BranchContext $context, Settings $settings, ClientTimeline $timeline, StartEntitlementToday $start): View
    {
        $list = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')
            ->where('person_id', $this->personId)
            ->orderByDesc('starts_on')->orderByDesc('id')
            ->get();
        $branchId = $this->branchId === '' ? null : (int) $this->branchId;
        $today = app(BranchToday::class);
        $todayFor = fn (int $id): CarbonImmutable => $today->handle($id);
        $locale = app()->getLocale();
        $frise = $timeline->for($list, $todayFor, $locale);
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
            'pauseMax' => fn (int $id): int => (int) $settings->get('entitlements.pause_max_days', $id),
            'locale' => app()->getLocale(),
        ]);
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
            // L'en-tête de la fiche (statut, « Puis … ») et le journal se redessinent.
            $this->dispatch('client-entitlements-changed');
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();
        }
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
