<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Actions\TransferEntitlement;
use App\Modules\Entitlements\Data\TransferInput;
use App\Modules\Entitlements\Enums\TransferReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Organization\Contracts\Branches;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Le tiroir « Transférer » de la fiche client, pour la direction : à qui (un autre client, ou la
 * même personne dans une autre salle), où, pourquoi, et ce qui changera pour chacun avant de
 * confirmer.
 */
final class ClientTransfer extends Component
{
    #[Locked]
    public int $personId;

    /** L'abonnement ouvert dans le tiroir ; vide = fermé. */
    #[Locked]
    public string $rightId = '';

    /** « other » : un autre client ; « self » : la même personne, dans une autre salle. */
    public string $to = 'other';

    public string $search = '';

    #[Locked]
    public ?int $toPersonId = null;

    public string $toBranch = '';

    public string $why = 'moving';

    public string $detail = '';

    public string $error = '';

    public function mount(int $personId): void
    {
        abort_unless(Gate::allows('entitlements.transfer'), 403);
        $this->personId = $personId;
    }

    #[On('transfer-open')]
    public function open(string $id): void
    {
        abort_unless(Gate::allows('entitlements.transfer'), 403);
        $right = $this->find($id);
        $this->rightId = $right->public_id;
        $this->to = 'other';
        $this->search = '';
        $this->toPersonId = null;
        $this->toBranch = (string) $right->branch_id;
        $this->why = TransferReason::Moving->value;
        $this->detail = '';
        $this->error = '';
        $this->resetErrorBag();
    }

    public function close(): void
    {
        $this->rightId = '';
        $this->error = '';
    }

    /** La même personne ne reste pas dans la même salle : on propose d'emblée une autre salle. */
    public function updatedTo(): void
    {
        $this->toPersonId = null;
        $this->search = '';
        $this->error = '';
        if ($this->rightId === '') {
            return;
        }
        $from = $this->find($this->rightId)->branch_id;
        $others = array_values(array_filter(array_keys(app(Branches::class)->names()), fn (int $id): bool => $id !== $from));
        $this->toBranch = (string) ($this->to === 'self' && $others !== [] ? $others[0] : $from);
    }

    public function pick(string $publicId, Clients $clients): void
    {
        $card = $clients->find($publicId);
        if ($card === null || $card->id === $this->personId) {
            return;
        }
        $this->toPersonId = $card->id;
        $this->search = '';
        $this->error = '';
    }

    public function unpick(): void
    {
        $this->toPersonId = null;
        $this->error = '';
    }

    public function transfer(TransferEntitlement $transfer, Clients $clients, Branches $branches): void
    {
        abort_unless(Gate::allows('entitlements.transfer'), 403);
        $this->validate([
            'why' => ['required', 'in:'.implode(',', array_column(TransferReason::cases(), 'value'))],
            'detail' => [$this->why === TransferReason::Other->value ? 'required' : 'nullable', 'string', 'min:3', 'max:255'],
            'toBranch' => ['required', 'integer'],
        ], attributes: [
            'detail' => Translate::text('entitlements::entitlements.transfer.detail'),
        ]);
        $right = $this->find($this->rightId);
        $toPerson = $this->recipient();
        if ($toPerson === null) {
            $this->error = Translate::text('entitlements::entitlements.transfer.pick_first');

            return;
        }
        $this->error = '';
        try {
            $new = $transfer->handle($right, new TransferInput($toPerson, (int) $this->toBranch, TransferReason::from($this->why), $this->detail), $this->actorId());
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();

            return;
        }

        $card = $clients->findById($new->person_id);
        $branch = $branches->names([$new->branch_id])[$new->branch_id] ?? '';
        $day = fn (CarbonImmutable $d): string => str_replace(' ', "\u{00A0}", $d->settings(['locale' => app()->getLocale()])->isoFormat('ddd D MMM'));
        $text = $new->person_id === $this->personId
            ? Translate::text('entitlements::entitlements.transfer.done_moved', ['offer' => $new->offer_name, 'branch' => $branch, 'date' => $day($new->starts_on)])
            : Translate::text('entitlements::entitlements.transfer.done', ['offer' => $new->offer_name, 'name' => $card->name ?? '']);
        $this->rightId = '';
        $this->dispatch('entitlement-transferred', text: EntitlementRefused::oneDot($text), link: $new->person_id === $this->personId || $card === null ? null : route('clients.show', $card->publicId));
        // L'en-tête de la fiche, le journal et les entrées se redessinent.
        $this->dispatch('client-entitlements-changed');
    }

    public function render(TransferEntitlement $transfer, Clients $clients, Branches $branches): View
    {
        $right = $this->rightId === '' ? null : Entitlement::withSessionsUsed(Entitlement::query()->withoutGlobalScope('branch'))
            ->with(['pauses', 'closureRights.closure'])
            ->where('person_id', $this->personId)
            ->where('public_id', $this->rightId)
            ->first();
        $names = $branches->names();
        $recipient = $this->recipient();
        $branchId = (int) $this->toBranch;
        $plan = $right === null || ! array_key_exists($branchId, $names) ? null : $transfer->plan($right, $recipient, $branchId);
        // Ce qui bloque l'abonnement lui-même (pause, demande, suite déjà payée) : inutile de choisir qui ou où.
        $blocked = $right === null ? null : $transfer->plan($right, null, $right->branch_id)->refusal;
        $term = trim($this->search);

        return view('entitlements::livewire.client-transfer', [
            'right' => $right,
            'plan' => $plan,
            'blocked' => $blocked,
            'branches' => $names,
            'person' => $clients->findById($this->personId),
            'recipient' => $recipient === null ? null : $clients->findById($recipient),
            'matches' => $right !== null && $this->to === 'other' && $this->toPersonId === null && mb_strlen($term) >= 2
                ? array_values(array_filter($clients->search($term, 7), fn ($c): bool => $c->id !== $this->personId))
                : [],
            'reasons' => TransferReason::cases(),
            'locale' => app()->getLocale(),
        ]);
    }

    /** La personne qui reçoit : le client choisi, ou la même personne pour un changement de salle. */
    private function recipient(): ?int
    {
        return $this->to === 'self' ? $this->personId : $this->toPersonId;
    }

    private function find(string $publicId): Entitlement
    {
        return Entitlement::query()->withoutGlobalScope('branch')->with(['pauses', 'closureRights.closure'])
            ->where('person_id', $this->personId)->where('public_id', $publicId)->firstOrFail();
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
