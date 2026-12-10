<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Mail\InvitationMail;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateOrganizationProfile;
use App\Modules\Organization\Contracts\Branding;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Exceptions\InvalidSetting;
use App\Modules\Organization\Livewire\OrganizationProfile;
use App\Modules\Organization\Queries\BrandFromSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('public');
    useLicence(['max_branches' => 2]);
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branchA));
});

it('réserve l\'écran Organisation à la direction', function (): void {
    $this->actingAs($this->owner)->get(route('organization.profile'))->assertOk();
    $this->actingAs($this->manager)->get(route('organization.profile'))->assertForbidden();
});

it('enregistre l\'identité de l\'entreprise et l\'affiche partout', function (): void {
    Livewire::actingAs($this->owner)->test(OrganizationProfile::class)
        ->set('name', 'Club Démo Fitness')
        ->set('brandColor', '#1E66F5')
        ->set('currency', 'EUR')
        ->set('timezone', 'Europe/Paris')
        ->set('locale', 'en')
        ->set('contactEmail', 'Contact@Example.test')
        ->call('save')
        ->assertHasNoErrors();

    $settings = app(Settings::class);
    expect($settings->get('organization.name'))->toBe('Club Démo Fitness')
        ->and($settings->get('organization.brand_color'))->toBe('#1e66f5')
        ->and($settings->get('organization.contact_email'))->toBe('contact@example.test')
        ->and($settings->get('organization.timezone'))->toBe('Europe/Paris');

    app()->forgetScopedInstances();
    $this->get('/')->assertSee('Club Démo Fitness')->assertSee('--ng-brand:#1e66f5', false);
});

it('refuse une couleur ou une devise invalide', function (): void {
    Livewire::actingAs($this->owner)->test(OrganizationProfile::class)
        ->set('brandColor', 'orange')
        ->set('currency', 'euro')
        ->call('save')
        ->assertHasErrors(['brandColor', 'currency']);

    expect(fn () => app(UpdateOrganizationProfile::class)->handle(['organization.brand_color' => 'rouge']))
        ->toThrow(InvalidSetting::class);
});

it('remplace puis retire le logo', function (): void {
    Livewire::actingAs($this->owner)->test(OrganizationProfile::class)
        ->set('logo', UploadedFile::fake()->image('logo.png', 400, 120));

    $path = (string) app(Settings::class)->get('organization.logo_path');
    Storage::disk('public')->assertExists($path);

    Livewire::actingAs($this->owner)->test(OrganizationProfile::class)->call('removeLogo');
    Storage::disk('public')->assertMissing($path);
    expect(app(Settings::class)->get('organization.logo_path'))->toBe('');
});

it('refuse un logo SVG', function (): void {
    Livewire::actingAs($this->owner)->test(OrganizationProfile::class)
        ->set('logo', UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'))
        ->assertHasErrors('logo');
});

it('dérive une palette lisible de la couleur', function (): void {
    expect(BrandFromSettings::palette('#f39000')['--ng-on-brand'])->toBe('#1d1d1b')
        ->and(BrandFromSettings::palette('#1a237e')['--ng-on-brand'])->toBe('#ffffff');
});

it('signe les e-mails du nom de l\'entreprise', function (): void {
    app(UpdateOrganizationProfile::class)->handle(['organization.name' => 'Club Démo Fitness']);
    app()->forgetScopedInstances();

    $mail = new InvitationMail('Coach Démo', 'https://example.test/lien');
    expect($mail->envelope()->subject)->toContain('Club Démo Fitness')
        ->and(app(Branding::class)->current()->name)->toBe('Club Démo Fitness');
});
