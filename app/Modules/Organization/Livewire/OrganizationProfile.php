<?php

declare(strict_types=1);

namespace App\Modules\Organization\Livewire;

use App\Modules\Organization\Actions\UpdateLogo;
use App\Modules\Organization\Actions\UpdateOrganizationProfile;
use App\Modules\Organization\Contracts\Branding;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Exceptions\InvalidSetting;
use App\Support\I18n\Translate;
use DateTimeZone;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Identité de l'entreprise : nom, logo, couleur, devise, fuseau, langue, contact.
 */
#[Layout('layouts::admin')]
final class OrganizationProfile extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $brandColor = '';

    public string $currency = '';

    public string $timezone = '';

    public string $locale = '';

    public string $contactEmail = '';

    public string $contactPhone = '';

    /** @var UploadedFile|null */
    public $logo = null;

    /** @var UploadedFile|null Version claire du logo, pour les fonds sombres. */
    public $logoDark = null;

    public function mount(Settings $settings): void
    {
        $this->authorizeAccess();
        $this->name = (string) $settings->get('organization.name');
        $this->brandColor = (string) $settings->get('organization.brand_color');
        $this->currency = (string) $settings->get('organization.currency');
        $this->timezone = (string) $settings->get('organization.timezone');
        $this->locale = (string) $settings->get('organization.locale');
        $this->contactEmail = (string) $settings->get('organization.contact_email');
        $this->contactPhone = (string) $settings->get('organization.contact_phone');
    }

    public function save(UpdateOrganizationProfile $update): void
    {
        $this->authorizeAccess();
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'brandColor' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'timezone' => ['required', 'timezone:all'],
            'locale' => ['required', 'in:'.implode(',', (array) config('app.supported_locales', ['fr']))],
            'contactEmail' => ['nullable', 'email', 'max:190'],
            'contactPhone' => ['nullable', 'string', 'max:40'],
        ]);

        try {
            $update->handle([
                'organization.name' => $this->name,
                'organization.brand_color' => $this->brandColor,
                'organization.currency' => $this->currency,
                'organization.timezone' => $this->timezone,
                'organization.locale' => $this->locale,
                'organization.contact_email' => $this->contactEmail,
                'organization.contact_phone' => $this->contactPhone,
            ], $this->actorId());
        } catch (InvalidSetting $e) {
            $this->addError('name', $e->getMessage());

            return;
        }

        session()->flash('organization.saved', true);
        // Recharge pour appliquer tout de suite le nom et la couleur dans l'en-tête.
        $this->redirect(route('organization.profile'), navigate: false);
    }

    public function updatedLogo(UpdateLogo $update): void
    {
        $this->authorizeAccess();
        $this->validate(['logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024']]);

        if ($this->logo instanceof UploadedFile) {
            $update->handle($this->logo, $this->actorId());
        }
        $this->logo = null;
        $this->redirect(route('organization.profile'), navigate: false);
    }

    public function removeLogo(UpdateLogo $update): void
    {
        $this->authorizeAccess();
        $update->handle(null, $this->actorId());
        $this->redirect(route('organization.profile'), navigate: false);
    }

    public function updatedLogoDark(UpdateLogo $update): void
    {
        $this->authorizeAccess();
        $this->validate(['logoDark' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024']]);

        if ($this->logoDark instanceof UploadedFile) {
            $update->handle($this->logoDark, $this->actorId(), dark: true);
        }
        $this->logoDark = null;
        $this->redirect(route('organization.profile'), navigate: false);
    }

    public function removeLogoDark(UpdateLogo $update): void
    {
        $this->authorizeAccess();
        $update->handle(null, $this->actorId(), dark: true);
        $this->redirect(route('organization.profile'), navigate: false);
    }

    public function render(Branding $branding): View
    {
        return view('organization::livewire.profile', [
            'brand' => $branding->current(),
            'timezones' => DateTimeZone::listIdentifiers(),
            'locales' => (array) config('app.supported_locales', ['fr']),
        ])->title(Translate::text('organization::organization.profile.title'));
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }

    private function authorizeAccess(): void
    {
        abort_unless(Gate::allows('organization.manage_settings'), 403);
    }
}
