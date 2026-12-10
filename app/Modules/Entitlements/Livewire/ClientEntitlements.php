<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\ResumeEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Panneau « Droits d'accès » de la fiche client : liste, ajout, pause, reprise, annulation.
 * Les actions ne portent que sur les droits de la succursale choisie (scope de succursale).
 */
final class ClientEntitlements extends Component
{
    #[Locked]
    public int $personId;

    public string $offer = '';

    public string $branchId = '';

    public string $startsOn = '';

    /** Droit sur lequel une action est ouverte (pause ou annulation). */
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

    public function render(Branches $branches, Offers $offers, BranchContext $context, Settings $settings): View
    {
        $list = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')
            ->where('person_id', $this->personId)
            ->orderByDesc('starts_on')->orderByDesc('id')
            ->get();
        $branchId = $this->branchId === '' ? null : (int) $this->branchId;
        $today = app(BranchToday::class);

        return view('entitlements::livewire.client', [
            'entitlements' => $list,
            'todayFor' => fn (int $id): CarbonImmutable => $today->handle($id),
            'branches' => $branches->names(),
            'offers' => $branchId !== null ? $offers->publicForBranch($branchId, app()->getLocale()) : [],
            'currentBranch' => $context->id(),
            'canGrant' => Gate::allows('entitlements.grant'),
            'canPause' => Gate::allows('entitlements.pause'),
            'canCancel' => Gate::allows('entitlements.cancel'),
            'pauseMax' => fn (int $id): int => (int) $settings->get('entitlements.pause_max_days', $id),
            'locale' => app()->getLocale(),
        ]);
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
