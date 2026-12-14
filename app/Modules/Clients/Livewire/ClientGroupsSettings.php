<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\AdoptNameSuffix;
use App\Modules\Clients\Actions\ArchiveConvention;
use App\Modules\Clients\Actions\ArchiveTag;
use App\Modules\Clients\Actions\SaveConvention;
use App\Modules\Clients\Actions\SaveTag;
use App\Modules\Clients\Data\ConventionInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Convention;
use App\Modules\Clients\Models\Tag;
use App\Modules\Clients\Queries\ClientGroups;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Réglages › Conventions et étiquettes (direction) : les partenaires dont les membres portent un
 * badge, et la liste fermée des étiquettes. Rien ne s'efface : on termine, on retire, on reprend.
 */
#[Layout('layouts::admin')]
final class ClientGroupsSettings extends Component
{
    private const string ABILITY = 'clients.configure';

    /** Couleurs proposées pour les badges, lisibles sur fond clair et distinctes entre elles. */
    public const array PALETTE = ['#1d5fc4', '#1f7a4d', '#b42318', '#6b3fa0', '#0f7c86', '#a35200', '#c2185b', '#5d5a53'];

    /** Modèles de départ : type de partenaire => [couleur, matricule demandé]. */
    public const array TEMPLATES = [
        'administration' => ['#1d5fc4', true],
        'company' => ['#0f7c86', true],
        'school' => ['#6b3fa0', true],
        'association' => ['#1f7a4d', false],
    ];

    /** « new », l'identifiant public de la convention modifiée, ou null. */
    public ?string $editing = null;

    public ?string $template = null;

    public string $name = '';

    public string $badge = '';

    public string $color = self::PALETTE[0];

    public bool $asksReference = false;

    public string $newTag = '';

    public ?string $renaming = null;

    public string $tagName = '';

    public string $notice = '';

    public function mount(): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
    }

    public function startConvention(?string $template = null): void
    {
        $this->resetErrorBag();
        [$color, $asks] = self::TEMPLATES[$template] ?? [self::PALETTE[0], false];
        $this->editing = 'new';
        $this->template = isset(self::TEMPLATES[$template]) ? $template : null;
        $this->name = '';
        $this->badge = '';
        $this->color = $color;
        $this->asksReference = $asks;
    }

    public function editConvention(string $id): void
    {
        $this->resetErrorBag();
        $convention = $this->convention($id);
        $this->editing = $convention->public_id;
        $this->template = null;
        $this->name = $convention->name->in();
        $this->badge = $convention->badge;
        $this->color = $convention->color;
        $this->asksReference = $convention->asks_reference;
    }

    public function cancelConvention(): void
    {
        $this->resetErrorBag();
        $this->editing = null;
    }

    public function saveConvention(SaveConvention $save): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'badge' => ['required', 'string', 'max:12'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        $existing = $this->editing !== null && $this->editing !== 'new' ? $this->convention($this->editing) : null;
        try {
            $convention = $save->handle(new ConventionInput($this->name, $this->badge, $this->color, $this->asksReference), $existing, $this->actorId());
        } catch (ClientRefused $e) {
            $this->addError('name', $e->getMessage());

            return;
        }
        $this->editing = null;
        $this->notice = Translate::text('clients::clients.groups.convention_saved', ['name' => $convention->name->in()]);
    }

    public function archiveConvention(string $id, ArchiveConvention $archive, bool $archived = true): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $convention = $this->convention($id);
        try {
            $archive->handle($convention, $archived);
        } catch (ClientRefused $e) {
            $this->notice = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('clients::clients.groups.'.($archived ? 'convention_archived' : 'convention_restored'), ['name' => $convention->name->in()]);
    }

    public function adopt(string $id, AdoptNameSuffix $adopt): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $convention = $this->convention($id);
        $count = $adopt->handle($convention);
        $this->notice = trans_choice('clients::clients.groups.adopted', $count, ['count' => $count, 'name' => $convention->name->in()]);
    }

    public function addTag(SaveTag $save, ?string $name = null): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        try {
            $tag = $save->handle($name ?? $this->newTag);
        } catch (ClientRefused $e) {
            $this->addError('newTag', $e->getMessage());

            return;
        }
        $this->newTag = '';
        $this->resetErrorBag('newTag');
        $this->notice = Translate::text('clients::clients.groups.tag_added', ['name' => $tag->name->in()]);
    }

    public function renameTag(string $id): void
    {
        $this->resetErrorBag();
        $this->renaming = $id;
        $this->tagName = $this->tag($id)->name->in();
    }

    public function saveTagName(SaveTag $save): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        if ($this->renaming === null) {
            return;
        }
        try {
            $save->handle($this->tagName, $this->tag($this->renaming));
        } catch (ClientRefused $e) {
            $this->addError('tagName', $e->getMessage());

            return;
        }
        $this->renaming = null;
    }

    public function archiveTag(string $id, ArchiveTag $archive, bool $archived = true): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $tag = $archive->handle($this->tag($id), $archived);
        $this->notice = Translate::text('clients::clients.groups.'.($archived ? 'tag_archived' : 'tag_restored'), ['name' => $tag->name->in()]);
    }

    public function render(ClientGroups $groups, AdoptNameSuffix $adopt): View
    {
        $conventions = $groups->conventions(withArchived: true);
        $active = $conventions->reject(fn (Convention $c): bool => $c->isArchived())->values();
        $tags = $groups->tags(withArchived: true);
        $activeTags = $tags->reject(fn (Tag $t): bool => $t->archived_at !== null)->values();
        $taken = $activeTags->map(fn (Tag $t): string => mb_strtolower($t->name->in()))->all();

        return view('clients::livewire.groups-settings', [
            'conventions' => $active,
            'archived' => $conventions->filter(fn (Convention $c): bool => $c->isArchived())->values(),
            'legacy' => $active->mapWithKeys(fn (Convention $c): array => [$c->id => $adopt->candidates($c)->count()])->all(),
            'tags' => $activeTags,
            'archivedTags' => $tags->filter(fn (Tag $t): bool => $t->archived_at !== null)->values(),
            'suggestions' => array_values(array_filter(
                (array) trans('clients::clients.groups.tag_suggestions'),
                fn (mixed $s): bool => is_string($s) && ! in_array(mb_strtolower($s), $taken, true),
            )),
            'palette' => self::PALETTE,
            'templates' => array_keys(self::TEMPLATES),
        ])->title(Translate::text('clients::clients.groups.title'));
    }

    private function convention(string $id): Convention
    {
        return Convention::query()->where('public_id', $id)->firstOrFail();
    }

    private function tag(string $id): Tag
    {
        return Tag::query()->where('public_id', $id)->firstOrFail();
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
