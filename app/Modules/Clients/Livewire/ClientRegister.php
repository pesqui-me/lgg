<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\AssignConvention;
use App\Modules\Clients\Actions\ChangeClientPhoto;
use App\Modules\Clients\Actions\ClaimPreRegistration;
use App\Modules\Clients\Actions\NormalizeClient;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\SetClientTags;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Enums\ClientSource;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Exceptions\PossibleDuplicates;
use App\Modules\Clients\Models\Convention;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Models\PreRegistration;
use App\Modules\Clients\Queries\ClientDirectory;
use App\Modules\Clients\Queries\ClientGroups;
use App\Modules\Clients\Queries\DuplicateFinder;
use App\Modules\Clients\Queries\PendingPreRegistrations;
use App\Modules\Clients\Support\ClientPhoto;
use App\Modules\Clients\Support\Phone;
use App\Modules\Clients\Support\TypedClient;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Inscription express au comptoir : prénom, nom, téléphone, photo, et c'est fini. Le reste
 * (naissance, urgence, parrain, provenance) se complète « plus tard » en un geste. Une fiche
 * qui ressemble s'affiche dès la saisie du téléphone, avec sa photo, pour éviter le doublon.
 * Une pré-inscription faite sur le téléphone du client (code scanné, numéro tapé ou liste des
 * personnes en attente) remplit la fiche et apporte son selfie.
 */
#[Layout('layouts::admin')]
final class ClientRegister extends Component
{
    use WithFileUploads;

    public string $firstName = '';

    public string $lastName = '';

    public string $phone = '';

    public string $email = '';

    public string $birthDate = '';

    public string $emergencyName = '';

    public string $emergencyPhone = '';

    public ?int $referrerId = null;

    public string $referrerSearch = '';

    public string $source = '';

    /** Convention choisie (identifiant public), et le matricule si elle en demande un. */
    public string $conventionId = '';

    public string $conventionRef = '';

    /** @var list<int> étiquettes choisies */
    public array $tagIds = [];

    /** Photo prise et recadrée au poste, en attente de la création de la fiche. */
    public ?TemporaryUploadedFile $photo = null;

    /** @var list<int> fiches écartées par « Ce n'est pas lui / elle » */
    public array $distinct = [];

    /** Code de la pré-inscription reprise, s'il y en a une. */
    #[Locked]
    public ?string $preCode = null;

    /** Le selfie de la pré-inscription sera la photo de la fiche (tant que l'accueil ne l'écarte pas). */
    #[Locked]
    public bool $usePrePhoto = false;

    public function mount(PendingPreRegistrations $pending): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $pre = request()->query('pre');
        if (is_string($pre) && $pre !== '') {
            $this->resume($pre, $pending);

            return;
        }
        $typed = request()->query('q');
        $this->prefill(is_string($typed) ? $typed : '');
    }

    /** Reprend une pré-inscription : ses champs remplissent la fiche, son selfie devient la photo. */
    public function resume(string $code, PendingPreRegistrations $pending): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $pre = $pending->byCode($code);
        if ($pre === null) {
            $this->addError('pre', Translate::text('clients::clients.register.pre.gone'));

            return;
        }
        $prefix = app(NormalizeClient::class)->prefix();
        $this->preCode = $pre->code;
        $this->firstName = $pre->first_name;
        $this->lastName = $pre->last_name;
        $this->phone = Phone::local($pre->phone, $prefix);
        $this->birthDate = $pre->birth_date?->toDateString() ?? '';
        $this->distinct = [];
        $this->photo = null;
        $this->usePrePhoto = $pre->photo_path !== null;
        $this->dispatch('ng-photo-preset', url: $this->usePrePhoto ? $pending->card($pre)->photoUrl : null);
    }

    /** Abandonne la reprise : la fiche redevient vierge, la pré-inscription reste en attente. */
    public function forgetPre(): void
    {
        $this->reset(['preCode', 'usePrePhoto', 'firstName', 'lastName', 'phone', 'birthDate', 'distinct', 'photo']);
        $this->resetErrorBag();
        $this->dispatch('ng-photo-preset', url: null);
    }

    public function notThem(int $id): void
    {
        if (! in_array($id, $this->distinct, true)) {
            $this->distinct[] = $id;
        }
    }

    public function pickReferrer(int $id): void
    {
        $this->referrerId = Person::query()->whereKey($id)->whereNull('merged_into_id')->exists() ? $id : null;
        $this->referrerSearch = '';
    }

    public function clearReferrer(): void
    {
        $this->referrerId = null;
    }

    public function toggleTag(int $id): void
    {
        $this->tagIds = in_array($id, $this->tagIds, true)
            ? array_values(array_diff($this->tagIds, [$id]))
            : [...$this->tagIds, $id];
    }

    public function forgetPhoto(): void
    {
        $this->photo = null;
        $this->usePrePhoto = false;
    }

    public function create(RegisterClient $register, ChangeClientPhoto $photos, DuplicateFinder $finder, BranchContext $context, PendingPreRegistrations $pending, ClaimPreRegistration $claim): void
    {
        $this->register($register, $photos, $finder, $context, $pending, $claim, sell: false);
    }

    public function createAndSell(RegisterClient $register, ChangeClientPhoto $photos, DuplicateFinder $finder, BranchContext $context, PendingPreRegistrations $pending, ClaimPreRegistration $claim): void
    {
        $this->register($register, $photos, $finder, $context, $pending, $claim, sell: true);
    }

    public function render(DuplicateFinder $finder, NormalizeClient $normalize, Settings $settings, PendingPreRegistrations $pending, ClientGroups $groups): View
    {
        $conventions = $groups->conventions();
        $prefix = $normalize->prefix();
        $typedPhone = Phone::withPrefix($this->phone, $prefix);
        $current = $this->preCode === null ? null : $pending->byCode($this->preCode);
        // Le numéro tapé est celui d'une personne pré-inscrite : on propose de reprendre ce qu'elle a rempli.
        $phoneMatch = $this->preCode === null ? $pending->byPhone($typedPhone) : null;

        return view('clients::livewire.register', [
            'prefix' => $prefix,
            'phoneShown' => $typedPhone !== null && strlen((string) preg_replace('/\D+/', '', $typedPhone)) >= 6 ? Phone::display($typedPhone, $prefix) : null,
            'lookalikes' => $this->lookalikes($finder, $prefix),
            'referrer' => $this->referrerId !== null ? Person::query()->find($this->referrerId) : null,
            'referrerResults' => $this->referrerResults(),
            'sources' => ClientSource::cases(),
            'canSell' => Route::has('sales.create') && Gate::allows('sales.sell'),
            'codePrefix' => mb_strtoupper(trim((string) $settings->get('clients.code_prefix'))),
            'pre' => $current,
            'preSince' => $current === null ? null : $this->since($current),
            'prePhotoUrl' => $current !== null && $this->usePrePhoto ? $pending->card($current)->photoUrl : null,
            'phoneMatch' => $phoneMatch === null ? null : ['code' => $phoneMatch->code, 'name' => $phoneMatch->fullName(), 'since' => $this->since($phoneMatch)],
            'waiting' => $this->preCode === null ? $this->waiting($pending) : [],
            'waitingCount' => $this->preCode === null ? $pending->count() : 0,
            'conventions' => $conventions,
            'chosenConvention' => $conventions->firstWhere('public_id', $this->conventionId),
            'tags' => $groups->tags(),
        ])->title(Translate::text('clients::clients.register.title'));
    }

    private function register(RegisterClient $register, ChangeClientPhoto $photos, DuplicateFinder $finder, BranchContext $context, PendingPreRegistrations $pending, ClaimPreRegistration $claim, bool $sell): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $this->validate([
            'firstName' => ['required', 'string', 'max:80'],
            'lastName' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:32', 'required_without:email'],
            'email' => ['nullable', 'email', 'max:190'],
            'birthDate' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'emergencyName' => ['nullable', 'string', 'max:120'],
            'emergencyPhone' => ['nullable', 'string', 'max:32'],
            'source' => ['nullable', 'in:'.implode(',', array_column(ClientSource::cases(), 'value'))],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'conventionRef' => ['nullable', 'string', 'max:40'],
            'tagIds' => ['array'],
            'tagIds.*' => ['integer'],
        ], [
            'phone.required_without' => Translate::text('clients::clients.errors.contact_required'),
        ]);

        $input = new ClientInput(
            $this->firstName,
            $this->lastName,
            $this->phone,
            $this->email,
            $this->birthDate === '' ? null : CarbonImmutable::parse($this->birthDate),
            homeBranchId: $context->id(),
            emergencyName: $this->emergencyName,
            emergencyPhone: $this->emergencyPhone,
            referrerId: $this->referrerId,
            source: ClientSource::tryFrom($this->source),
        );

        // Créer malgré une ressemblance n'est possible que si chaque fiche proposée a été écartée.
        $matches = $this->matches($finder, app(NormalizeClient::class)->prefix())->pluck('id')->all();
        $confirmed = $matches !== [] && array_diff($matches, $this->distinct) === [];

        try {
            $person = $register->handle($input, $this->actorId(), $confirmed);
        } catch (PossibleDuplicates) {
            $this->addError('phone', Translate::text('clients::clients.register.check_first'));

            return;
        } catch (ClientRefused $e) {
            $this->addError('firstName', $e->getMessage());

            return;
        }

        $message = Translate::text('clients::clients.form.created', ['code' => (string) $person->code]);
        if ($this->photo !== null) {
            try {
                $photos->handle($person, (string) file_get_contents($this->photo->getRealPath()));
            } catch (ClientRefused $e) {
                $message .= ' '.$e->getMessage();
            }
        }
        $pre = $this->preCode === null ? null : $pending->byCode($this->preCode);
        if ($pre !== null) {
            $claim->handle($pre, $person->refresh(), $this->usePrePhoto);
        }
        $this->applyGroups($person);
        session()->flash('clients.saved', $message);

        $this->redirect($sell && Route::has('sales.create') && Gate::allows('sales.sell')
            ? route('sales.create', ['client' => $person->code])
            : route('clients.show', $person->public_id), navigate: true);
    }

    /**
     * Fiches qui ressemblent à ce qui est tapé, sauf celles déjà écartées.
     *
     * @return list<array{id: int, publicId: string, code: string, name: string, since: string, photoUrl: string|null, phone: string, reason: string}>
     */
    private function lookalikes(DuplicateFinder $finder, string $prefix): array
    {
        return array_values($this->matches($finder, $prefix)
            ->reject(fn (Person $p): bool => in_array($p->id, $this->distinct, true))
            ->map(fn (Person $p): array => [
                'id' => $p->id,
                'publicId' => $p->public_id,
                'code' => (string) $p->code,
                'name' => $p->fullName(),
                'since' => $p->created_at->settings(['locale' => app()->getLocale()])->isoFormat('MMMM YYYY'),
                'photoUrl' => ClientPhoto::url($p),
                'phone' => Phone::display($p->phone, $prefix),
                'reason' => $this->reason($p, $prefix),
            ])->all());
    }

    /**
     * @return Collection<int, Person>
     */
    private function matches(DuplicateFinder $finder, string $prefix): Collection
    {
        $phone = Phone::withPrefix($this->phone, $prefix);
        $email = trim($this->email) === '' ? null : $this->email;
        if (Phone::key($phone) === null && $email === null) {
            return collect();
        }

        return $finder->find($this->firstName, $this->lastName, $phone, $email, $this->birthDate === '' ? null : $this->birthDate)
            ->filter(fn (Person $p): bool => $p->merged_into_id === null)->values();
    }

    private function reason(Person $p, string $prefix): string
    {
        if ($p->phone_key !== null && $p->phone_key === Phone::key(Phone::withPrefix($this->phone, $prefix))) {
            return 'phone';
        }

        return $p->email !== null && $p->email === mb_strtolower(trim($this->email)) ? 'email' : 'name';
    }

    /**
     * @return list<array{id: int, name: string, code: string, photoUrl: string|null}>
     */
    private function referrerResults(): array
    {
        if (mb_strlen(trim($this->referrerSearch)) < 2) {
            return [];
        }

        return array_values(ClientDirectory::filter(Person::query()->whereNull('merged_into_id'), $this->referrerSearch)
            ->orderBy('last_name')->limit(5)->get()
            ->map(fn (Person $p): array => ['id' => $p->id, 'name' => $p->fullName(), 'code' => (string) $p->code, 'photoUrl' => ClientPhoto::url($p)])
            ->all());
    }

    /** Convention et étiquettes choisies à l'inscription (une convention terminée est ignorée). */
    private function applyGroups(Person $person): void
    {
        $convention = $this->conventionId === '' ? null : Convention::query()->active()->where('public_id', $this->conventionId)->first();
        if ($convention !== null) {
            app(AssignConvention::class)->handle($person, $convention, $convention->asks_reference ? $this->conventionRef : null);
        }
        if ($this->tagIds !== []) {
            app(SetClientTags::class)->handle($person, $this->tagIds, $this->actorId());
        }
    }

    /**
     * Les dernières pré-inscriptions en attente, à reprendre d'un clic.
     *
     * @return list<array{code: string, name: string, since: string, photoUrl: string|null}>
     */
    private function waiting(PendingPreRegistrations $pending): array
    {
        return array_values($pending->recent(4)->map(fn (PreRegistration $pre): array => [
            'code' => $pre->code,
            'name' => $pre->fullName(),
            'since' => $this->since($pre),
            'photoUrl' => $pending->card($pre)->photoUrl,
        ])->all());
    }

    private function since(PreRegistration $pre): string
    {
        return $pre->updated_at->settings(['locale' => app()->getLocale()])->diffForHumans();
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
