<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\NormalizeClient;
use App\Modules\Clients\Actions\TagClients;
use App\Modules\Clients\Data\ListStatus;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Convention;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Models\PreRegistration;
use App\Modules\Clients\Models\Tag;
use App\Modules\Clients\Queries\ClientDirectory;
use App\Modules\Clients\Queries\ClientGroups;
use App\Modules\Clients\Queries\ClientListing;
use App\Modules\Clients\Queries\PendingPreRegistrations;
use App\Modules\Clients\Support\ClientPhoto;
use App\Modules\Clients\Support\Phone;
use App\Modules\Clients\Support\WhatsApp;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Branding;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\ClientSegment;
use App\Support\I18n\Translate;
use App\Support\Ui\Initials;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Liste des clients : chercher, filtrer d'un toucher (actifs, expirent bientôt, à relancer, en
 * pause, pré-inscrits, sans photo, une convention, une étiquette), puis agir sur la ligne
 * (renouveler, relancer, finir l'inscription) ou sur une sélection (message WhatsApp, étiquette).
 */
#[Layout('layouts::admin')]
final class ClientList extends Component
{
    use WithPagination;

    /** Au-delà, l'envoi un par un dans WhatsApp n'a plus de sens. */
    public const int MAX_MESSAGES = 50;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'filtre', except: ClientListing::ALL)]
    public string $filter = ClientListing::ALL;

    #[Url(as: 'tri', except: ClientListing::SORT_RECENT)]
    public string $sort = ClientListing::SORT_RECENT;

    /** @var list<string> identifiants publics des fiches cochées */
    public array $selected = [];

    /** Le message WhatsApp à envoyer à la sélection (null = fenêtre fermée). */
    public ?string $message = null;

    public string $notice = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('clients.view'), 403);
        if (! in_array($this->sort, [ClientListing::SORT_RECENT, ClientListing::SORT_NAME], true)) {
            $this->sort = ClientListing::SORT_RECENT;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSort(): void
    {
        $this->resetPage();
    }

    public function pick(string $filter): void
    {
        $this->filter = $filter;
        $this->selected = [];
        $this->notice = '';
        $this->resetPage();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->message = null;
    }

    public function tagSelected(string $tagId, bool $add, TagClients $tags): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $tag = Tag::query()->where('public_id', $tagId)->firstOrFail();
        $by = auth()->id();
        try {
            $count = $tags->handle($this->selectedIds(), $tag, $add, is_int($by) ? $by : null);
        } catch (ClientRefused $e) {
            $this->notice = $e->getMessage();

            return;
        }
        $this->notice = trans_choice('clients::clients.list.bulk.'.($add ? 'tagged' : 'untagged'), $count, ['count' => $count, 'tag' => $tag->name->in()]);
        $this->selected = [];
    }

    public function compose(Branding $branding): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $this->message = Translate::text('clients::clients.list.bulk.default_message', [
            'token' => Translate::text('clients::clients.list.bulk.token'),
            'club' => $branding->current()->name,
        ]);
    }

    public function closeMessage(): void
    {
        $this->message = null;
    }

    public function render(ClientListing $listing, ClientGroups $groups, PendingPreRegistrations $pending, BranchContext $context, Branches $branches, NormalizeClient $normalize, Branding $branding): View
    {
        $branchId = $context->id();
        $segments = $listing->segments($branchId);
        $counts = $listing->counts($segments);
        $conventions = $groups->conventions()->filter(fn ($c): bool => $c->members_count > 0)->values();
        $tags = $groups->tags();
        $preCount = $pending->count();
        $chips = $this->chips($counts, $preCount, $conventions, $tags);
        if (! collect($chips)->contains('key', $this->filter)) {
            $this->filter = ClientListing::ALL;
        }

        $canManage = Gate::allows('clients.manage');
        $prefix = $normalize->prefix();
        $pre = $this->filter === ClientListing::PRE || ($this->filter === ClientListing::ALL && $this->getPage() === 1)
            ? $this->preRegistrations($this->filter === ClientListing::PRE ? 100 : 3, $prefix)
            : [];

        $clients = $this->filter === ClientListing::PRE ? null : $listing->page($this->filter, $this->search, $this->sort, $segments, $this->getPage());
        $rows = $clients === null ? [] : $this->rows(collect($clients->items()), $branchId, $prefix, $branches, $branding, $canManage);

        return view('clients::livewire.list', [
            'clients' => $clients,
            'rows' => $rows,
            'pre' => $pre,
            'preCount' => $preCount,
            'chips' => $chips,
            'total' => $counts[ClientListing::ALL],
            'ordered' => in_array($this->filter, [ClientSegment::Ending->value, ClientSegment::Lapsed->value], true),
            'tags' => $tags,
            'canManage' => $canManage,
            'selectable' => $canManage && $this->filter !== ClientListing::ARCHIVED,
            // Les pré-inscriptions ne sont pas encore des clients : rien à exporter.
            'exportable' => Gate::allows('clients.export') && $this->filter !== ClientListing::PRE,
            'messages' => $this->message === null ? [] : $this->messages($this->message, $prefix),
        ])->title(Translate::text('clients::clients.list.title'));
    }

    /**
     * @param  array<string, int>  $counts
     * @param  Collection<int, Convention>  $conventions
     * @param  Collection<int, Tag>  $tags
     * @return list<array{key: string, label: string, count: int, kind: string, color?: string}>
     */
    private function chips(array $counts, int $preCount, Collection $conventions, Collection $tags): array
    {
        $l = fn (string $key): string => Translate::text('clients::clients.list.filters.'.$key);
        $chips = [['key' => ClientListing::ALL, 'label' => $l('all'), 'count' => $counts[ClientListing::ALL], 'kind' => 'status']];
        foreach (ClientSegment::cases() as $segment) {
            if (($counts[$segment->value] ?? 0) > 0 || $this->filter === $segment->value) {
                $chips[] = ['key' => $segment->value, 'label' => $l($segment->value), 'count' => $counts[$segment->value] ?? 0, 'kind' => 'status'];
            }
        }
        if ($preCount > 0 || $this->filter === ClientListing::PRE) {
            $chips[] = ['key' => ClientListing::PRE, 'label' => $l('pre'), 'count' => $preCount, 'kind' => 'status'];
        }
        if ($counts[ClientListing::NO_PHOTO] > 0 || $this->filter === ClientListing::NO_PHOTO) {
            $chips[] = ['key' => ClientListing::NO_PHOTO, 'label' => $l('nophoto'), 'count' => $counts[ClientListing::NO_PHOTO], 'kind' => 'status'];
        }
        foreach ($conventions as $convention) {
            $chips[] = ['key' => ClientListing::CONVENTION.$convention->public_id, 'label' => $convention->name->in(), 'count' => (int) $convention->members_count, 'kind' => 'convention', 'color' => $convention->color];
        }
        foreach ($tags as $tag) {
            if ($tag->people_count > 0) {
                $chips[] = ['key' => ClientListing::TAG.$tag->public_id, 'label' => $tag->name->in(), 'count' => (int) $tag->people_count, 'kind' => 'tag'];
            }
        }
        if ($counts[ClientListing::ARCHIVED] > 0 || $this->filter === ClientListing::ARCHIVED) {
            $chips[] = ['key' => ClientListing::ARCHIVED, 'label' => $l('archived'), 'count' => $counts[ClientListing::ARCHIVED], 'kind' => 'archived'];
        }

        return $chips;
    }

    /**
     * @param  Collection<int, Person>  $people
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $people, ?int $branchId, string $prefix, Branches $branches, Branding $branding, bool $canManage): array
    {
        $checks = app()->bound(ClientAccess::class) && $this->filter !== ClientListing::ARCHIVED
            ? app(ClientAccess::class)->for(array_values($people->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()), $branchId)
            : [];
        $names = $branches->names();
        $several = count($names) > 1;
        $canSell = Gate::allows('sales.sell');
        $club = $branding->current()->name;
        $locale = app()->getLocale();

        return array_values($people->map(function (Person $person) use ($checks, $names, $several, $canSell, $canManage, $club, $locale, $prefix): array {
            $status = ListStatus::of($checks[$person->id] ?? null);
            $remind = null;
            if ($canManage && $status->remind) {
                $remind = WhatsApp::link($person->phone, Translate::text('clients::clients.list.remind_message', [
                    'name' => $person->first_name,
                    'offer' => (string) $status->offerName,
                    'date' => $status->endsOn?->settings(['locale' => $locale])->isoFormat('D MMMM') ?? '',
                    'club' => $club,
                ]));
            }

            return [
                'id' => $person->public_id,
                'name' => $person->fullName(),
                'code' => (string) $person->code,
                'phone' => Phone::display($person->phone, $prefix),
                'photo' => ClientPhoto::url($person),
                'initials' => Initials::of($person->fullName()),
                'badge' => ClientDirectory::badge($person),
                'status' => $status,
                'renew' => $canSell && $status->renew ? route('sales.create', array_filter(['client' => $person->code, 'offre' => $status->offerCode])) : null,
                'remind' => $remind,
                'since' => $person->created_at->settings(['locale' => $locale])->isoFormat('MMM YYYY'),
                'branch' => $several ? ($names[$person->home_branch_id] ?? null) : null,
                'archived' => $person->trashed(),
            ];
        })->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function preRegistrations(int $limit, string $prefix): array
    {
        $query = PreRegistration::query()->valid()->latest('updated_at');
        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.mb_strtolower($term).'%';
            $key = Phone::key($term);
            $query->where(function ($q) use ($like, $key, $term): void {
                $q->whereRaw("LOWER(CONCAT(first_name, ' ', last_name)) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(CONCAT(last_name, ' ', first_name)) LIKE ?", [$like])
                    ->orWhere('code', mb_strtoupper(PreRegistration::codeFrom($term) ?? $term));
                if ($key !== null) {
                    $q->orWhere('phone_key', 'like', '%'.$key);
                }
            });
        }
        $locale = app()->getLocale();

        return array_values($query->limit($limit)->get()->map(fn (PreRegistration $p): array => [
            'code' => $p->code,
            'name' => $p->fullName(),
            'phone' => Phone::display($p->phone, $prefix),
            'initials' => Initials::of($p->fullName()),
            'photo' => $p->photo_path === null ? null : route('clients.pre.photo', ['pre' => $p->public_id, 'v' => $p->updated_at->getTimestamp()]),
            'since' => $p->created_at->settings(['locale' => $locale])->diffForHumans(),
            'expires' => $p->expires_at->settings(['locale' => $locale])->isoFormat('D MMM'),
            'resume' => route('clients.create', ['pre' => $p->code]),
        ])->all());
    }

    /**
     * Le message de chaque client choisi, prénom compris, avec son lien WhatsApp.
     *
     * @return list<array{id: string, name: string, phone: string, link: string|null}>
     */
    private function messages(string $template, string $prefix): array
    {
        $token = Translate::text('clients::clients.list.bulk.token');

        return array_values(Person::query()->whereIn('public_id', array_slice($this->selected, 0, self::MAX_MESSAGES))->orderBy('first_name')->get()
            ->map(fn (Person $p): array => [
                'id' => $p->public_id,
                'name' => $p->fullName(),
                'phone' => Phone::display($p->phone, $prefix),
                'link' => WhatsApp::link($p->phone, str_replace($token, $p->first_name, $template)),
            ])->all());
    }

    /**
     * @return list<int>
     */
    private function selectedIds(): array
    {
        return array_values(Person::query()->whereIn('public_id', $this->selected)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
    }
}
