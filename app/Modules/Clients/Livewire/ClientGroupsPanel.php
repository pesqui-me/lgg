<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\AssignConvention;
use App\Modules\Clients\Actions\SetClientTags;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Convention;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientGroups;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Panneau de la fiche : la convention du client (et son matricule) et ses étiquettes.
 * Chaque toucher enregistre aussitôt ; le coach voit sans pouvoir changer.
 */
final class ClientGroupsPanel extends Component
{
    #[Locked]
    public int $personId;

    public string $reference = '';

    public string $saved = '';

    public function mount(int $personId): void
    {
        abort_unless(Gate::allows('clients.view'), 403);
        $this->personId = $personId;
        $this->reference = (string) $this->person()->convention_ref;
    }

    public function pickConvention(?string $id, AssignConvention $assign): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $person = $this->person();
        $convention = $id === null ? null : Convention::query()->where('public_id', $id)->firstOrFail();
        try {
            $assign->handle($person, $convention, $convention?->id === $person->convention_id ? $this->reference : '');
        } catch (ClientRefused $e) {
            $this->addError('convention', $e->getMessage());

            return;
        }
        $this->reference = (string) $person->convention_ref;
        $this->saved = 'convention';
        $this->dispatch('client-groups-changed');
    }

    public function saveReference(AssignConvention $assign): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $person = $this->person();
        try {
            $assign->handle($person, $person->convention, $this->reference);
        } catch (ClientRefused $e) {
            $this->addError('reference', $e->getMessage());

            return;
        }
        $this->resetErrorBag('reference');
        $this->saved = 'reference';
    }

    public function toggleTag(int $tagId, SetClientTags $tags): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $person = $this->person();
        $current = $person->tags()->pluck('client_tags.id')->map(fn (mixed $id): int => (int) $id)->values()->all();
        $wanted = in_array($tagId, $current, true) ? array_values(array_diff($current, [$tagId])) : [...$current, $tagId];
        $id = auth()->id();
        $tags->handle($person, $wanted, is_int($id) ? $id : null);
        $this->saved = 'tags';
    }

    public function render(ClientGroups $groups): View
    {
        $person = $this->person()->load(['convention', 'tags']);
        $conventions = $groups->conventions();
        if ($person->convention !== null && $person->convention->isArchived()) {
            $conventions->push($person->convention);
        }
        $tags = $groups->tags();
        foreach ($person->tags as $tag) {
            if (! $tags->contains('id', $tag->id)) {
                $tags->push($tag);
            }
        }

        return view('clients::livewire.groups-panel', [
            'person' => $person,
            'conventions' => $conventions,
            'tags' => $tags,
            'chosen' => $person->tags->pluck('id')->all(),
            'canManage' => Gate::allows('clients.manage'),
            'canConfigure' => Gate::allows('clients.configure'),
        ]);
    }

    private function person(): Person
    {
        return Person::query()->findOrFail($this->personId);
    }
}
