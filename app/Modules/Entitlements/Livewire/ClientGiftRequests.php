<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Actions\AcceptGiftRequest;
use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Actions\GiftDays;
use App\Modules\Entitlements\Actions\RefuseGiftRequest;
use App\Modules\Entitlements\Actions\WithdrawGiftRequest;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementGift;
use App\Modules\Entitlements\Queries\PausePreview;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branding;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * En tête de la fiche client : les jours offerts que le gérant demande à la direction, avec ce
 * qu'ils changeraient. La direction accorde ou refuse (un mot pour le gérant, facultatif) ;
 * l'équipe voit la demande en attente et peut la retirer. Après l'accord, un lien WhatsApp
 * prévient le client. Rien ne s'affiche sans demande.
 */
final class ClientGiftRequests extends Component
{
    #[Locked]
    public int $personId;

    /** La demande en cours de refus (un mot pour le gérant). */
    public string $refusing = '';

    public string $why = '';

    public string $error = '';

    /** La demande qu'on vient d'accorder : on propose de prévenir le client. */
    #[Locked]
    public ?string $granted = null;

    public function mount(int $personId): void
    {
        abort_unless(Gate::allows('entitlements.gift'), 403);
        $this->personId = $personId;
    }

    /** Le gérant vient d'envoyer une demande depuis le tiroir « Offrir des jours ». */
    #[On('gift-requested')]
    public function refreshAfterRequest(): void {}

    public function accept(string $publicId, AcceptGiftRequest $accept): void
    {
        abort_unless(Gate::allows('entitlements.gift_any'), 403);
        $this->decide($publicId, fn (EntitlementGift $request) => $accept->handle($request, $this->actorId()));
        if ($this->error === '') {
            $this->granted = $publicId;
        }
    }

    public function startRefusal(string $publicId): void
    {
        abort_unless(Gate::allows('entitlements.gift_any'), 403);
        $this->refusing = $publicId;
        $this->why = '';
        $this->error = '';
    }

    public function refuse(RefuseGiftRequest $refuse): void
    {
        abort_unless(Gate::allows('entitlements.gift_any'), 403);
        $this->validate(['why' => ['nullable', 'string', 'max:300']]);
        $this->decide($this->refusing, fn (EntitlementGift $request) => $refuse->handle($request, $this->why, $this->actorId()));
    }

    public function cancelRefusal(): void
    {
        $this->refusing = '';
        $this->error = '';
    }

    public function withdraw(string $publicId, WithdrawGiftRequest $withdraw): void
    {
        $this->decide($publicId, fn (EntitlementGift $request) => $withdraw->handle($request, $this->actorId()));
    }

    public function dismiss(): void
    {
        $this->granted = null;
    }

    public function render(GiftDays $gift, PausePreview $preview, BranchToday $today, Clients $clients, Branding $branding, StaffDirectory $staff): View
    {
        $pending = EntitlementGift::query()->withoutGlobalScope('branch')->pending()->where('person_id', $this->personId)->orderBy('id')->get();
        $rights = $pending->isEmpty() && $this->granted === null ? collect() : Entitlement::query()->withoutGlobalScope('branch')->with('pauses')
            ->where('person_id', $this->personId)->whereNull('cancelled_at')->get();
        $todayFor = fn (int $id): CarbonImmutable => $today->handle($id);
        $names = $staff->names(array_values(array_filter($pending->pluck('requested_by')->all(), 'is_int')));
        $rows = $pending->map(function (EntitlementGift $request) use ($rights, $gift, $preview, $todayFor, $names): array {
            $right = $rights->firstWhere('id', $request->entitlement_id);
            $refusal = $right === null ? null : $gift->rightRefusal($right, $request->days);

            return [
                'request' => $request,
                'right' => $right,
                'by' => $request->requested_by === null ? '' : ($names[$request->requested_by] ?? ''),
                'refusal' => $right === null ? __('entitlements::entitlements.errors.gift_not_allowed') : $refusal?->getMessage(),
                'preview' => $right === null || $refusal !== null ? null : $preview->for($rights, $right, $todayFor($right->branch_id), $request->days, $todayFor),
            ];
        })->all();

        $done = $this->granted === null ? null : EntitlementGift::query()->withoutGlobalScope('branch')->with('entitlement.pauses')
            ->where('person_id', $this->personId)->where('public_id', $this->granted)->first();

        return view('entitlements::livewire.client-gifts', [
            'rows' => $rows,
            'done' => $done,
            'whatsapp' => $done === null ? null : $this->whatsApp($done, $clients, $branding),
            'canDecide' => Gate::allows('entitlements.gift_any'),
            'locale' => app()->getLocale(),
        ]);
    }

    /**
     * @param  callable(EntitlementGift): mixed  $action
     */
    private function decide(string $publicId, callable $action): void
    {
        $this->error = '';
        $request = EntitlementGift::query()->withoutGlobalScope('branch')->where('person_id', $this->personId)->where('public_id', $publicId)->firstOrFail();
        try {
            $action($request);
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->refusing = '';
        $this->why = '';
        // La frise, l'en-tête et le journal de la fiche se redessinent.
        $this->dispatch('client-entitlements-changed');
        $this->dispatch('gift-request-answered');
    }

    /** Le message WhatsApp prêt à envoyer au client : les jours offerts et la nouvelle fin. */
    private function whatsApp(EntitlementGift $gift, Clients $clients, Branding $branding): ?string
    {
        $end = $gift->entitlement->endsOn();
        if ($end === null) {
            return null;
        }
        $text = trans_choice('entitlements::entitlements.gift.wa', $gift->days, [
            'count' => $gift->days,
            'name' => $clients->findById($this->personId)->firstName ?? '',
            'offer' => $gift->entitlement->offer_name,
            'date' => $end->settings(['locale' => app()->getLocale()])->isoFormat('ddd D MMM'),
            'club' => $branding->current()->name,
        ]);

        return $clients->whatsApp($this->personId, preg_replace('/(?<=\p{L})\.\./u', '.', $text) ?? $text);
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
