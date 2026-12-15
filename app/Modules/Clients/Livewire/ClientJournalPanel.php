<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\AddClientNote;
use App\Modules\Clients\Actions\CompleteClientReminder;
use App\Modules\Clients\Actions\DeleteClientNote;
use App\Modules\Clients\Actions\PinClientNote;
use App\Modules\Clients\Enums\NoteAudience;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientJournalFeed;
use App\Modules\Clients\Support\ClientToday;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Le journal de la fiche : écrire une note (pour toute l'équipe, les coachs ou la direction ;
 * « à savoir » ou rappel daté), puis tout ce qui s'est passé, filtrable d'un toucher. Toute
 * l'équipe peut écrire (le coach aussi : une blessure, une préférence) ; épingler est pour
 * l'accueil et au-dessus.
 */
final class ClientJournalPanel extends Component
{
    public const int STEP = 20;

    #[Locked]
    public int $personId;

    public string $filter = ClientJournalFeed::ALL;

    public string $draft = '';

    public bool $pin = false;

    /** Qui lira la note (NoteAudience). */
    public string $audience = 'team';

    /** Date du rappel (AAAA-MM-JJ), vide pour une simple note. */
    public string $remindOn = '';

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
        $audience = NoteAudience::tryFrom($this->audience);
        abort_unless($audience !== null && in_array($audience, NoteAudience::writable(), true), 403);
        $this->validate(['remindOn' => ['nullable', 'date_format:Y-m-d']]);
        try {
            $add->handle($this->person(), $this->draft, $pin, $this->actorId(), $audience,
                $this->remindOn === '' ? null : CarbonImmutable::parse($this->remindOn));
        } catch (ClientRefused $e) {
            $this->addError('draft', $e->getMessage());

            return;
        }
        $this->reset('draft', 'pin', 'audience', 'remindOn');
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

    public function completeReminder(string $noteId, CompleteClientReminder $complete): void
    {
        abort_unless(Gate::allows('clients.view'), 403);
        try {
            $complete->handle($this->note($noteId), $this->actorId());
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

    /** Une note épinglée ou retirée depuis l'en-tête de la fiche, un accord ou un abonnement changé : le journal se redessine. */
    #[On('client-notes-changed')]
    #[On('client-consents-changed')]
    #[On('client-entitlements-changed')]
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
            'audiences' => NoteAudience::writable(),
            'minDate' => CarbonImmutable::now($this->timezone($branchId, $branches))->toDateString(),
            'canModerate' => Gate::allows('clients.merge'),
            'me' => $this->actorId(),
            'archived' => $person->trashed(),
            'locale' => app()->getLocale(),
            'tz' => $this->timezone($branchId, $branches),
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

    /** Une note que la personne connectée peut lire : on n'agit pas sur une note d'un autre public. */
    private function note(string $id): ClientNote
    {
        return ClientNote::query()->where('person_id', $this->personId)->where('public_id', $id)
            ->visibleTo(NoteAudience::readable(), $this->actorId())
            ->firstOrFail();
    }

    /** En vue « toutes les succursales », l'heure de la première succursale (comme l'accueil). */
    private function timezone(?int $branchId, Branches $branches): string
    {
        return ($branchId === null ? null : $branches->timezone($branchId)) ?? app(ClientToday::class)->zone();
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
