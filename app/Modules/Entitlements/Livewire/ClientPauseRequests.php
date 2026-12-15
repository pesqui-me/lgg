<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Actions\AcceptPauseRequest;
use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\RefusePauseRequest;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementPauseRequest;
use App\Modules\Entitlements\Queries\PausePreview;
use App\Modules\Organization\Contracts\Branding;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * En tête de la fiche client : la pause demandée depuis le téléphone, avec ce qu'elle changerait,
 * à accepter ou à refuser (motif lu par le client). Après la réponse, un lien WhatsApp prévient
 * le client, message déjà écrit. Rien ne s'affiche sans demande en attente.
 */
final class ClientPauseRequests extends Component
{
    #[Locked]
    public int $personId;

    /** Dans la liste de Relances : le nom du client, avec le lien vers sa fiche. */
    #[Locked]
    public bool $withName = false;

    /** La demande en cours de refus (motif à écrire). */
    public string $refusing = '';

    public string $why = '';

    public string $error = '';

    /** La demande à laquelle on vient de répondre : on propose de prévenir le client. */
    #[Locked]
    public ?string $answered = null;

    public function mount(int $personId, bool $withName = false): void
    {
        abort_unless(Gate::allows('entitlements.view'), 403);
        $this->personId = $personId;
        $this->withName = $withName;
    }

    public function accept(string $publicId, AcceptPauseRequest $accept): void
    {
        abort_unless(Gate::allows('entitlements.pause'), 403);
        $this->decide($publicId, fn (EntitlementPauseRequest $request) => $accept->handle($request, $this->actorId()));
    }

    public function startRefusal(string $publicId): void
    {
        $this->refusing = $publicId;
        $this->why = '';
        $this->error = '';
    }

    public function refuse(RefusePauseRequest $refuse): void
    {
        abort_unless(Gate::allows('entitlements.pause'), 403);
        $this->decide($this->refusing, fn (EntitlementPauseRequest $request) => $refuse->handle($request, $this->why, $this->actorId()));
    }

    public function cancelRefusal(): void
    {
        $this->refusing = '';
        $this->error = '';
    }

    public function dismiss(): void
    {
        $this->answered = null;
    }

    public function render(PauseEntitlement $pause, PausePreview $preview, BranchToday $today, Clients $clients, Branding $branding): View
    {
        $pending = EntitlementPauseRequest::query()->pending()->where('person_id', $this->personId)->orderBy('id')->get();
        $rights = $pending->isEmpty() ? collect() : Entitlement::query()->withoutGlobalScope('branch')->with('pauses')
            ->where('person_id', $this->personId)->whereNull('cancelled_at')->get();
        $todayFor = fn (int $id): CarbonImmutable => $today->handle($id);
        $rows = $pending->map(function (EntitlementPauseRequest $request) use ($rights, $pause, $preview, $todayFor): array {
            $right = $rights->firstWhere('id', $request->entitlement_id);
            $day = $todayFor($request->branch_id);
            $start = $request->starts_on->lt($day) ? $day : $request->starts_on;
            $refusal = $right === null ? EntitlementRefused::because('pause_not_allowed') : $pause->refusal($right, $start, $request->days);

            return [
                'request' => $request,
                'right' => $right,
                'start' => $start,
                'late' => ! $start->equalTo($request->starts_on),
                'refusal' => $refusal?->getMessage(),
                'preview' => $right === null || $refusal !== null ? null : $preview->for($rights, $right, $start, $request->days, $todayFor),
            ];
        })->all();

        $answered = $this->answered === null ? null : EntitlementPauseRequest::query()->with('entitlement.pauses')->where('person_id', $this->personId)->where('public_id', $this->answered)->first();

        $card = $this->withName ? $clients->findById($this->personId) : null;

        return view('entitlements::livewire.client-requests', [
            'client' => $card === null ? null : ['name' => $card->name, 'url' => route('clients.show', $card->publicId)],
            'rows' => $rows,
            'answer' => $answered,
            'whatsapp' => $answered === null ? null : $clients->whatsApp($this->personId, $this->message($answered, $clients, $branding)),
            'canDecide' => Gate::allows('entitlements.pause'),
            'locale' => app()->getLocale(),
        ]);
    }

    /**
     * @param  callable(EntitlementPauseRequest): mixed  $action
     */
    private function decide(string $publicId, callable $action): void
    {
        $this->error = '';
        $request = EntitlementPauseRequest::query()->where('person_id', $this->personId)->where('public_id', $publicId)->firstOrFail();
        try {
            $action($request);
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->answered = $publicId;
        $this->refusing = '';
        $this->why = '';
        // La frise, l'en-tête et le journal de la fiche se redessinent.
        $this->dispatch('client-entitlements-changed');
        $this->dispatch('pause-request-answered');
    }

    /** Le message WhatsApp prêt à envoyer au client, dans la langue de l'accueil. */
    private function message(EntitlementPauseRequest $request, Clients $clients, Branding $branding): string
    {
        $first = $clients->findById($this->personId)->firstName ?? '';
        $day = fn (CarbonImmutable $d): string => $d->settings(['locale' => app()->getLocale()])->isoFormat('ddd D MMM');
        $pause = $request->pause_id === null ? null : $request->entitlement->pauses->firstWhere('id', $request->pause_id);
        $replace = ['name' => $first, 'club' => $branding->current()->name];

        $text = $request->accepted === true && $pause !== null
            ? Translate::text('entitlements::entitlements.requests.wa_accepted', $replace + ['from' => $day($pause->starts_on), 'to' => $day($pause->ends_on), 'back' => $day($pause->ends_on->addDay())])
            : Translate::text('entitlements::entitlements.requests.wa_refused', $replace + ['why' => (string) $request->refusal]);

        // Une date abrégée en fin de phrase (« 4 janv. ») garde un seul point.
        return preg_replace('/(?<=\p{L})\.\./u', '.', $text) ?? $text;
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
