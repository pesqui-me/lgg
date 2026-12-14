<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\EraseClient;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Person;
use App\Support\Clients\ClientErasure;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Fenêtre « Effacer ses données » de la fiche (direction) : ce qui part, ce qui reste, ce qu'il
 * faut d'abord régler, puis le code du client à taper pour confirmer.
 */
final class ClientEraseDialog extends Component
{
    #[Locked]
    public int $personId;

    /** La fenêtre a été ouverte : les vérifications des autres modules sont faites. */
    public bool $checked = false;

    public string $confirm = '';

    public function mount(int $personId): void
    {
        abort_unless(Gate::allows('clients.erase'), 403);
        $this->personId = $personId;
    }

    public function check(): void
    {
        $this->checked = true;
    }

    public function erase(EraseClient $erase): void
    {
        abort_unless(Gate::allows('clients.erase'), 403);
        $this->resetErrorBag();
        $person = $this->person();
        if (mb_strtoupper(trim($this->confirm)) !== (string) $person->code) {
            $this->addError('confirm', Translate::text('clients::clients.erase.mismatch', ['code' => (string) $person->code]));

            return;
        }
        $by = auth()->id();
        try {
            $erase->handle($person, is_int($by) ? $by : null);
        } catch (ClientRefused $e) {
            $this->addError('confirm', $e->getMessage());

            return;
        }
        session()->flash('clients.saved', Translate::text('clients::clients.erase.done'));
        $this->redirect(route('clients.show', $person->public_id), navigate: true);
    }

    public function render(ClientErasure $erasure): View
    {
        $person = $this->person();

        return view('clients::livewire.erase-dialog', [
            'person' => $person,
            // Seulement à l'ouverture : la fiche s'affiche sans interroger les ventes et abonnements.
            'blockers' => $this->checked ? $erasure->blockers($person->id) : null,
        ]);
    }

    private function person(): Person
    {
        return Person::withTrashed()->whereNull('merged_into_id')->findOrFail($this->personId);
    }
}
