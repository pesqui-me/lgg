<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\IssueCardToken;
use App\Modules\Clients\Actions\RecordCardDelivery;
use App\Modules\Clients\Actions\RenewCardToken;
use App\Modules\Clients\Enums\CardMethod;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\MemberCards;
use App\Modules\Clients\Support\ClientToday;
use App\Modules\Organization\Contracts\Branding;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Bloc « Carte de membre » de la fiche : la carte en miniature, son modèle, la dernière
 * impression ou le dernier envoi, et les gestes (imprimer, envoyer sur WhatsApp, et « Nouveau
 * lien » quand le lien de la carte sur téléphone est perdu ou a été partagé).
 */
final class ClientCardPanel extends Component
{
    #[Locked]
    public int $personId;

    /** Le lien vient d'être remplacé : on propose de l'envoyer. */
    public bool $renewed = false;

    public function mount(int $personId, IssueCardToken $tokens): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $this->personId = $personId;
        $person = $this->person();
        if (! $person->trashed() && $person->merged_into_id === null) {
            $tokens->handle($person);
        }
    }

    /** La photo sur la carte suit l'accord du client. */
    #[On('client-consents-changed')]
    public function refreshConsents(): void {}

    /** WhatsApp vient de s'ouvrir avec le lien de la carte. */
    public function sent(RecordCardDelivery $record, BranchContext $context): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $by = auth()->id();
        $record->handle([$this->person()], CardMethod::WhatsApp, $context->id(), is_int($by) ? $by : null);
    }

    /** « Nouveau lien » : l'ancien lien et le QR code des cartes imprimées ne marchent plus. */
    public function renew(RenewCardToken $renew): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $by = auth()->id();
        $renew->handle($this->person(), is_int($by) ? $by : null);
        $this->renewed = true;
    }

    public function render(MemberCards $cards, Branding $branding, ClientToday $today): View
    {
        $person = $this->person();
        $card = $cards->one($person);

        return view('clients::livewire.card-panel', [
            'card' => $card,
            'date' => $card->lastAt?->setTimezone($today->zone())->settings(['locale' => app()->getLocale()])->isoFormat('D MMM YYYY'),
            'brand' => $branding->current(),
            'active' => ! $person->trashed() && $person->merged_into_id === null,
            // Remplacé après la dernière remise : le client a encore l'ancien lien.
            'stale' => $person->card_renewed_at !== null && ($card->lastAt === null || $card->lastAt->lt($person->card_renewed_at))
                ? $person->card_renewed_at->setTimezone($today->zone())->settings(['locale' => app()->getLocale()])->isoFormat('D MMM') : null,
        ]);
    }

    private function person(): Person
    {
        return Person::withTrashed()->with('convention')->findOrFail($this->personId);
    }
}
