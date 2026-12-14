<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\ChangePreRegistrationPhoto;
use App\Modules\Clients\Actions\NormalizeClient;
use App\Modules\Clients\Actions\PreRegisterClient;
use App\Modules\Clients\Data\PreRegistrationInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\PreRegistration;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Pré-inscription sur le téléphone du client, ouverte par le QR code de l'affiche du club :
 * nom, téléphone, selfie, puis un code à montrer à l'accueil. Sans compte, sans paiement.
 */
#[Layout('layouts::guest')]
final class PreRegister extends Component
{
    use WithFileUploads;

    /** Essais permis par appareil, par tranche de 10 minutes. */
    private const int MAX_ATTEMPTS = 5;

    #[Locked]
    public int $branchId = 0;

    #[Locked]
    public string $branchName = '';

    #[Locked]
    public ?string $preId = null;

    public string $step = 'form';

    public string $firstName = '';

    public string $lastName = '';

    public string $phone = '';

    public string $birthDate = '';

    public bool $whatsappOffers = false;

    /** Champ invisible : seul un robot le remplit. */
    public string $website = '';

    public ?TemporaryUploadedFile $photo = null;

    public function mount(string $club, Branches $branches, Settings $settings): void
    {
        $branch = $branches->findByCode(mb_strtoupper($club));
        abort_if($branch === null || $settings->get('clients.pre_registration', $branch->id) !== true, 404);
        $this->branchId = $branch->id;
        $this->branchName = $branch->name;
    }

    public function submit(PreRegisterClient $preRegister): void
    {
        $this->validate([
            'firstName' => ['required', 'string', 'max:80'],
            'lastName' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:32'],
            'birthDate' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
        ]);
        if ($this->website !== '') {
            abort(422);
        }
        $key = 'clients.pre:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $this->addError('phone', Translate::text('clients::clients.pre.too_many'));

            return;
        }
        RateLimiter::hit($key, 600);

        try {
            $pre = $preRegister->handle(new PreRegistrationInput(
                $this->branchId,
                $this->firstName,
                $this->lastName,
                $this->phone,
                $this->birthDate === '' ? null : CarbonImmutable::parse($this->birthDate),
                $this->whatsappOffers,
            ));
        } catch (ClientRefused $e) {
            $this->addError('phone', $e->getMessage());

            return;
        }
        $this->preId = $pre->public_id;
        $this->step = $pre->photo_path === null ? 'photo' : 'done';
    }

    public function savePhoto(ChangePreRegistrationPhoto $photos): void
    {
        $pre = $this->current();
        if ($pre === null) {
            $this->step = 'form';

            return;
        }
        $this->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192']]);
        try {
            $photos->handle($pre, (string) file_get_contents((string) $this->photo?->getRealPath()));
        } catch (ClientRefused $e) {
            $this->addError('photo', $e->getMessage());

            return;
        }
        $this->photo = null;
        $this->step = 'done';
    }

    public function skipPhoto(): void
    {
        if ($this->current() !== null) {
            $this->step = 'done';
        }
    }

    public function restart(): void
    {
        $this->reset(['preId', 'step', 'firstName', 'lastName', 'phone', 'birthDate', 'whatsappOffers', 'photo']);
    }

    public function render(NormalizeClient $normalize, Branches $branches): View
    {
        $pre = $this->current();
        $timezone = $branches->timezone($this->branchId) ?? 'UTC';

        return view('clients::livewire.pre-register', [
            'pre' => $pre,
            'prefix' => $normalize->prefix(),
            'until' => $pre?->expires_at->setTimezone($timezone)->settings(['locale' => app()->getLocale()])->isoFormat('dddd D MMMM'),
            'qrValue' => $pre === null ? null : PreRegistration::QR_PREFIX.$pre->code,
        ])->title(Translate::text('clients::clients.pre.title'));
    }

    private function current(): ?PreRegistration
    {
        if ($this->preId === null) {
            return null;
        }

        return PreRegistration::query()->withoutGlobalScopes()
            ->where('public_id', $this->preId)
            ->where('branch_id', $this->branchId)
            ->valid()
            ->first();
    }
}
