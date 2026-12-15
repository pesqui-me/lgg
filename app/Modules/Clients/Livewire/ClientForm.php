<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\ArchiveClient;
use App\Modules\Clients\Actions\ChangeClientPhoto;
use App\Modules\Clients\Actions\CompleteClientReminder;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\NormalizeClient;
use App\Modules\Clients\Actions\PinClientNote;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\RemoveClientPhoto;
use App\Modules\Clients\Actions\RestoreClient;
use App\Modules\Clients\Actions\UpdateClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ListStatus;
use App\Modules\Clients\Enums\Gender;
use App\Modules\Clients\Enums\NoteAudience;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Exceptions\PossibleDuplicates;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientDirectory;
use App\Modules\Clients\Queries\ToKnowNotes;
use App\Modules\Clients\Support\ClientPanels;
use App\Modules\Clients\Support\ClientPhoto;
use App\Modules\Clients\Support\ClientToday;
use App\Modules\Clients\Support\Phone;
use App\Modules\Clients\Support\TypedClient;
use App\Modules\Clients\Support\WhatsApp;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\ClientAlerts;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Fiche client sur une page : en-tête (photo, formule, gestes), notes « à savoir », journal,
 * contact ; modification, fusion d'un doublon et archivage dans des fenêtres. Garde aussi la
 * création directe (barre de commande).
 */
#[Layout('layouts::admin')]
final class ClientForm extends Component
{
    use WithFileUploads;

    public ?string $publicId = null;

    public string $firstName = '';

    public string $lastName = '';

    public string $phone = '';

    public string $email = '';

    public string $birthDate = '';

    public string $gender = '';

    public string $homeBranchId = '';

    public string $emergencyName = '';

    public string $emergencyPhone = '';

    /** La fenêtre « Modifier la fiche » est ouverte. */
    public bool $editing = false;

    /** La fenêtre « C'est un doublon » est ouverte. */
    public bool $merging = false;

    /** @var list<array{publicId: string, code: string, name: string, phone: string|null, email: string|null}> */
    public array $duplicates = [];

    public string $mergeCode = '';

    /** Nouvelle photo prise depuis la fiche, enregistrée aussitôt (savePhoto). */
    public ?TemporaryUploadedFile $photo = null;

    public function mount(BranchContext $context, ?string $client = null): void
    {
        abort_unless(Gate::allows('clients.view'), 403);

        if ($client === null) {
            abort_unless(Gate::allows('clients.manage'), 403);
            $this->homeBranchId = (string) ($context->id() ?? '');
            $typed = request()->query('q');
            $this->prefill(is_string($typed) ? $typed : '');

            return;
        }

        $person = Person::withTrashed()->where('public_id', $client)->orWhere('code', mb_strtoupper($client))->firstOrFail();
        if ($person->merged_into_id !== null) {
            $kept = Person::withTrashed()->find($person->merged_into_id);
            if ($kept !== null) {
                $this->redirect(route('clients.show', $kept->public_id), navigate: true);

                return;
            }
        }
        $this->publicId = $person->public_id;
        $this->firstName = $person->first_name;
        $this->lastName = $person->last_name;
        $this->phone = (string) $person->phone;
        $this->email = (string) $person->email;
        $this->birthDate = $person->birth_date?->toDateString() ?? '';
        $this->gender = $person->gender->value ?? '';
        $this->homeBranchId = (string) ($person->home_branch_id ?? '');
        $this->emergencyName = (string) $person->emergency_name;
        $this->emergencyPhone = (string) $person->emergency_phone;
    }

    /** Le panneau des conventions a changé quelque chose : l'en-tête (badge) se redessine. */
    #[On('client-groups-changed')]
    public function refreshGroups(): void {}

    /** Une note a été écrite, épinglée ou retirée : le bandeau « à savoir » se redessine. */
    #[On('client-notes-changed')]
    public function refreshNotes(): void {}

    /** Un document a été ajouté, remplacé ou retiré : les bandeaux d'expiration se redessinent. */
    #[On('client-documents-changed')]
    public function refreshDocuments(): void {}

    /** Un abonnement a été mis en pause, repris, commencé, annulé ou ajouté : le statut se redessine. */
    #[On('client-entitlements-changed')]
    public function refreshEntitlements(): void {}

    public function unpin(string $noteId, PinClientNote $pin): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $pin->handle($this->toKnowNote($noteId), false);
        $this->dispatch('client-notes-changed');
    }

    /** « Fait » sur un rappel du bandeau « à savoir ». */
    public function done(string $noteId, CompleteClientReminder $complete): void
    {
        abort_unless(Gate::allows('clients.view'), 403);
        $complete->handle($this->toKnowNote($noteId), $this->actorId());
        $this->dispatch('client-notes-changed');
    }

    public function save(RegisterClient $register, UpdateClient $update, bool $confirmed = false): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $this->validate([
            'firstName' => ['required', 'string', 'max:80'],
            'lastName' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:190'],
            'birthDate' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['nullable', 'in:'.implode(',', array_column(Gender::cases(), 'value'))],
            'homeBranchId' => ['nullable', 'integer'],
            'emergencyName' => ['nullable', 'string', 'max:120'],
            'emergencyPhone' => ['nullable', 'string', 'max:32'],
        ]);

        $current = $this->publicId !== null ? $this->person() : null;
        $input = new ClientInput(
            $this->firstName,
            $this->lastName,
            $this->phone,
            $this->email,
            $this->birthDate === '' ? null : CarbonImmutable::parse($this->birthDate),
            Gender::tryFrom($this->gender),
            $this->homeBranchId === '' ? null : (int) $this->homeBranchId,
            emergencyName: $this->emergencyName,
            emergencyPhone: $this->emergencyPhone,
            // Parrain et provenance se règlent à l'inscription : gardés tels quels ici.
            referrerId: $current?->referrer_id,
            source: $current?->source,
        );

        try {
            if ($this->publicId === null) {
                $person = $register->handle($input, $this->actorId(), $confirmed);
                session()->flash('clients.saved', Translate::text('clients::clients.form.created', ['code' => (string) $person->code]));
                $this->redirect(route('clients.show', $person->public_id), navigate: true);

                return;
            }
            $update->handle($this->person(), $input);
        } catch (PossibleDuplicates $e) {
            $this->duplicates = array_values($e->matches->map(fn (Person $p): array => [
                'publicId' => $p->public_id,
                'code' => (string) $p->code,
                'name' => $p->fullName(),
                'phone' => $p->phone,
                'email' => $p->email,
            ])->all());

            return;
        } catch (ClientRefused $e) {
            $this->addError('firstName', $e->getMessage());

            return;
        }

        $this->duplicates = [];
        $this->editing = false;
        session()->flash('clients.saved', Translate::text('clients::clients.form.saved'));
    }

    public function createAnyway(RegisterClient $register, UpdateClient $update): void
    {
        $this->save($register, $update, true);
    }

    public function savePhoto(ChangeClientPhoto $photos): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $this->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192']]);
        $file = $this->photo;
        $this->photo = null;
        if ($file === null) {
            return;
        }
        try {
            $photos->handle($this->person(), (string) file_get_contents($file->getRealPath()));
        } catch (ClientRefused $e) {
            $this->addError('photo', $e->getMessage());

            return;
        }
        $this->dispatch('ng-photo-changed', url: ClientPhoto::url($this->person()));
        session()->flash('clients.saved', Translate::text('clients::clients.photo.saved'));
    }

    public function removePhoto(RemoveClientPhoto $remove): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $remove->handle($this->person());
        $this->dispatch('ng-photo-changed', url: null);
        session()->flash('clients.saved', Translate::text('clients::clients.photo.removed'));
    }

    public function archive(ArchiveClient $archive): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $archive->handle($this->person());
        session()->flash('clients.saved', Translate::text('clients::clients.form.archived'));
    }

    public function restore(RestoreClient $restore): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        try {
            $restore->handle($this->person());
        } catch (ClientRefused $e) {
            $this->addError('firstName', $e->getMessage());
        }
    }

    public function merge(MergeClients $merge): void
    {
        abort_unless(Gate::allows('clients.merge'), 403);
        $this->validate(['mergeCode' => ['required', 'string', 'max:40']]);

        $removed = Person::query()->where('code', mb_strtoupper(trim($this->mergeCode)))->first();
        if ($removed === null) {
            $this->addError('mergeCode', Translate::text('clients::clients.errors.not_found'));

            return;
        }
        try {
            $merge->handle($this->person(), $removed, $this->actorId());
        } catch (ClientRefused $e) {
            $this->addError('mergeCode', $e->getMessage());

            return;
        }
        $this->mergeCode = '';
        $this->merging = false;
        session()->flash('clients.saved', Translate::text('clients::clients.merge.done', ['code' => (string) $removed->code]));
        $this->redirect(route('clients.show', (string) $this->publicId), navigate: true);
    }

    public function render(Branches $branches, ClientPanels $panels, BranchContext $context, NormalizeClient $normalize, StaffDirectory $staff, ToKnowNotes $toKnow): View
    {
        $person = $this->publicId !== null ? Person::withTrashed()->with(['convention', 'tags'])->where('public_id', $this->publicId)->first() : null;
        $allowed = fn (string $zone): array => array_keys(array_filter($panels->in($zone), fn (string $permission): bool => Gate::allows($permission)));

        return view('clients::livewire.form', [
            'person' => $person,
            'photoUrl' => $person !== null ? ClientPhoto::url($person) : null,
            'branches' => $branches->names(),
            'genders' => Gender::cases(),
            'canManage' => Gate::allows('clients.manage'),
            'canMerge' => Gate::allows('clients.merge'),
            'main' => $allowed(ClientPanels::MAIN),
            'aside' => $allowed(ClientPanels::ASIDE),
            'profile' => $person === null ? null : $this->profile($person, $context, $branches, $normalize, $staff, $toKnow),
            'alerts' => $person === null || $person->trashed() ? [] : app(ClientAlerts::class)->for($person->id),
        ])->title($person !== null ? $person->fullName() : Translate::text('clients::clients.form.new'));
    }

    /**
     * Ce que la fiche montre en lecture : la formule et les gestes de l'en-tête, les notes « à
     * savoir » (épinglées et rappels du jour), le contact.
     *
     * @return array<string, mixed>
     */
    private function profile(Person $person, BranchContext $context, Branches $branches, NormalizeClient $normalize, StaffDirectory $staff, ToKnowNotes $toKnow): array
    {
        $branchId = $context->id();
        $locale = app()->getLocale();
        $prefix = $normalize->prefix();
        $check = ! $person->trashed() && app()->bound(ClientAccess::class) ? (app(ClientAccess::class)->for([$person->id], $branchId)[$person->id] ?? null) : null;
        $status = ListStatus::of($check);
        $canSell = Gate::allows('sales.sell') && $branchId !== null && ! $person->trashed();
        $pinned = $toKnow->for($person->id);
        $names = $staff->names(array_values(array_filter($pinned->pluck('created_by')->all(), 'is_int')));
        $referrer = $person->referrer_id === null ? null : Person::withTrashed()->find($person->referrer_id);
        $date = fn (?CarbonImmutable $d, string $format): string => $d?->settings(['locale' => $locale])->isoFormat($format) ?? '';
        $eraser = $person->erased_by === null ? null : ($staff->names([$person->erased_by])[$person->erased_by] ?? null);
        $erasedOn = $date($person->erased_at?->setTimezone(app(ClientToday::class)->zone()), 'D MMMM YYYY');

        return [
            // « Données effacées le 14 décembre 2026 par Serge Adé. »
            'erased' => $person->erased_at === null ? null : ($eraser === null
                ? Translate::text('clients::clients.erase.banner_unknown', ['date' => $erasedOn])
                : Translate::text('clients::clients.erase.banner', ['date' => $erasedOn, 'who' => $eraser])),
            'status' => $check === null ? null : $status,
            'endsOn' => $check?->endsOn === null || $check->thenUntil !== null ? null : $date($check->endsOn, 'ddd D MMM'),
            'renew' => $canSell && $check !== null && $check->renewOfferCode !== null ? route('sales.create', ['client' => $person->code, 'offre' => $check->renewOfferCode]) : null,
            'sell' => $canSell ? route('sales.create', ['client' => $person->code]) : null,
            'since' => $date($person->created_at, 'MMMM YYYY'),
            'badge' => ClientDirectory::badge($person),
            'pinned' => array_values($pinned->map(fn (ClientNote $n): array => [
                'id' => $n->public_id,
                'body' => $n->body,
                'reminder' => ! $n->isPinned(),
                'meta' => implode(' · ', array_filter([
                    $n->isPinned() ? Translate::text('clients::clients.profile.to_know') : Translate::text('clients::clients.profile.reminder', ['date' => $date($n->remind_on, 'D MMM')]),
                    $n->audience !== NoteAudience::Team ? Translate::text('clients::clients.journal.for.'.$n->audience->value) : null,
                    $n->created_by !== null ? ($names[$n->created_by] ?? null) : null,
                    $n->isPinned() ? $date($n->created_at, 'D MMM YYYY') : null,
                ])),
            ])->all()),
            'phone' => Phone::display($person->phone, $prefix),
            'tel' => $person->phone === null ? null : 'tel:'.preg_replace('/[^\d+]/', '', $person->phone),
            'whatsapp' => WhatsApp::link($person->phone),
            'birth' => $person->birth_date === null ? null : Translate::text('clients::clients.profile.birth', [
                'date' => $date($person->birth_date, 'D MMMM YYYY'),
                'age' => (int) $person->birth_date->diffInYears(CarbonImmutable::now()),
            ]),
            'emergency' => $person->emergency_name === null && $person->emergency_phone === null ? null : [
                'name' => $person->emergency_name,
                'phone' => $person->emergency_phone === null ? null : Phone::display($person->emergency_phone, $prefix),
                'tel' => $person->emergency_phone === null ? null : 'tel:'.preg_replace('/[^\d+]/', '', $person->emergency_phone),
            ],
            'referrer' => $referrer === null ? null : ['name' => $referrer->fullName(), 'url' => route('clients.show', $referrer->public_id)],
            'referrals' => Person::query()->where('referrer_id', $person->id)->count(),
            'source' => $person->source === null ? null : Translate::text('clients::clients.sources.'.$person->source->value),
            'home' => $person->home_branch_id === null ? null : ($branches->names()[$person->home_branch_id] ?? null),
            'gender' => $person->gender === null ? null : Translate::text('clients::clients.genders.'.$person->gender->value),
        ];
    }

    /** Une note du bandeau, parmi celles que la personne connectée peut lire. */
    private function toKnowNote(string $noteId): ClientNote
    {
        return ClientNote::query()->where('person_id', $this->person()->id)->where('public_id', $noteId)
            ->visibleTo(NoteAudience::readable(), $this->actorId())
            ->firstOrFail();
    }

    private function person(): Person
    {
        return Person::withTrashed()->where('public_id', (string) $this->publicId)->firstOrFail();
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }

    /**
     * Ce qui a été tapé dans la barre de commande devient le point de départ de la fiche :
     * un téléphone, ou un prénom suivi du nom.
     */
    private function prefill(string $typed): void
    {
        $typed = trim(mb_substr($typed, 0, 80));
        if ($typed === '') {
            return;
        }

        if (TypedClient::isPhone($typed)) {
            $this->phone = $typed;

            return;
        }

        $words = preg_split('/\s+/u', $typed, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $this->firstName = mb_convert_case((string) array_shift($words), MB_CASE_TITLE);
        $this->lastName = implode(' ', $words);
    }
}
