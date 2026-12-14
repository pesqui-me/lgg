<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\AddClientNote;
use App\Modules\Clients\Actions\DeleteClientNote;
use App\Modules\Clients\Actions\PinClientNote;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientJournalFeed;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Le journal de la fiche : écrire une note (« à savoir » ou non), puis tout ce qui s'est passé,
 * filtrable d'un toucher. Toute l'équipe peut écrire (le coach aussi : une blessure, une
 * préférence) ; épingler est pour l'accueil et au-dessus.
 */
final class ClientJournalPanel extends Component
{
    public const int STEP = 20;

    #[Locked]
    public int $personId;

    public string $filter = ClientJournalFeed::ALL;

    public string $draft = '';

    public bool $pin = false;

    public int $limit = self::STEP;

    public function mount(int $personId): void
    {
        abort_unless(Gate::allows('clients.view'), 403);
        $this->personId = $personId;
    }

    public function show(string $filter, ClientJournalFeed $feed): void
    {
        $this->filter = in_array($filter, $feed->filters(), true) ? $filter : ClientJournalFeed::ALL;
        $this->limit = self::STEP;
    }

    public function more(): void
    {
        $this->limit += self::STEP;
    }

    public function addNote(AddClientNote $add): void
    {
        abort_unless(Gate::allows('clients.view'), 403);
        $pin = $this->pin && Gate::allows('clients.manage');
        try {
            $add->handle($this->person(), $this->draft, $pin, $this->actorId());
        } catch (ClientRefused $e) {
            $this->addError('draft', $e->getMessage());

            return;
        }
        $this->reset('draft', 'pin');
        $this->resetErrorBag();
        $this->dispatch('client-notes-changed');
    }

    public function togglePin(string $noteId, PinClientNote $pin): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $note = $this->note($noteId);
        try {
            $pin->handle($note, ! $note->isPinned());
        } catch (ClientRefused $e) {
            $this->refuse($e);

            return;
        }
        $this->dispatch('client-notes-changed');
    }

    public function deleteNote(string $noteId, DeleteClientNote $delete): void
    {
        abort_unless(Gate::allows('clients.view'), 403);
        try {
            $delete->handle($this->note($noteId), $this->actorId(), Gate::allows('clients.merge'));
        } catch (ClientRefused $e) {
            $this->refuse($e);

            return;
        }
        $this->dispatch('client-notes-changed');
    }

    /** Une note épinglée ou retirée depuis l'en-tête de la fiche : le journal se redessine. */
    #[On('client-notes-changed')]
    public function refresh(): void {}

    public function render(ClientJournalFeed $feed, BranchContext $context, Branches $branches): View
    {
        $branchId = $context->id();
        $person = Person::withTrashed()->findOrFail($this->personId);
        $rows = $feed->rows($person, $this->filter, $this->limit + 1);

        return view('clients::livewire.journal', [
            'rows' => array_slice($rows, 0, $this->limit),
            'hasMore' => count($rows) > $this->limit,
            'filters' => $feed->filters(),
            'canPin' => Gate::allows('clients.manage'),
            'canModerate' => Gate::allows('clients.merge'),
            'me' => $this->actorId(),
            'archived' => $person->trashed(),
            'locale' => app()->getLocale(),
            'tz' => ($branchId === null ? null : $branches->timezone($branchId)) ?? (string) config('app.timezone'),
        ]);
    }

    /** Un geste refusé sur une note : le message s'affiche au-dessus du journal, seul. */
    private function refuse(ClientRefused $e): void
    {
        $this->resetErrorBag();
        $this->addError('journal', $e->getMessage());
    }

    private function person(): Person
    {
        return Person::query()->findOrFail($this->personId);
    }

    private function note(string $id): ClientNote
    {
        return ClientNote::query()->where('person_id', $this->personId)->where('public_id', $id)->firstOrFail();
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
