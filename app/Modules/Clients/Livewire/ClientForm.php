<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\ArchiveClient;
use App\Modules\Clients\Actions\ChangeClientPhoto;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\RemoveClientPhoto;
use App\Modules\Clients\Actions\RestoreClient;
use App\Modules\Clients\Actions\UpdateClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Enums\Gender;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Exceptions\PossibleDuplicates;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Support\ClientPanels;
use App\Modules\Clients\Support\ClientPhoto;
use App\Modules\Clients\Support\TypedClient;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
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
 * Fiche client : création (avec alerte doublon), modification, archivage et fusion d'un doublon.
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

    public string $notes = '';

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
        $this->notes = (string) $person->notes;
    }

    /** Le panneau des conventions a changé quelque chose : l'en-tête (badge) se redessine. */
    #[On('client-groups-changed')]
    public function refreshGroups(): void {}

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
            'notes' => ['nullable', 'string', 'max:2000'],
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
            $this->notes,
            // Champs « plus tard » de l'inscription express : gardés tels quels ici.
            emergencyName: $current?->emergency_name,
            emergencyPhone: $current?->emergency_phone,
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
        session()->flash('clients.saved', Translate::text('clients::clients.merge.done', ['code' => (string) $removed->code]));
        $this->redirect(route('clients.show', (string) $this->publicId), navigate: true);
    }

    public function render(Branches $branches, ClientPanels $panels): View
    {
        $person = $this->publicId !== null ? Person::withTrashed()->where('public_id', $this->publicId)->first() : null;

        return view('clients::livewire.form', [
            'person' => $person,
            'photoUrl' => $person !== null ? ClientPhoto::url($person) : null,
            'branches' => $branches->names(),
            'genders' => Gender::cases(),
            'canManage' => Gate::allows('clients.manage'),
            'canMerge' => Gate::allows('clients.merge'),
            'panels' => array_keys(array_filter($panels->all(), fn (string $permission): bool => Gate::allows($permission))),
        ])->title($person !== null ? $person->fullName() : Translate::text('clients::clients.form.new'));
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
