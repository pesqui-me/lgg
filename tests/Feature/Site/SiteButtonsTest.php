<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Livewire\OrganizationProfile;
use App\Modules\Site\Actions\UpdateSiteButtons;
use App\Modules\Site\Exceptions\SiteRefused;
use App\Modules\Site\Livewire\Studio;
use App\Modules\Site\Queries\SiteButtons;
use App\Modules\Site\Support\WhatsappNumber;
use App\Support\Money\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportAutoInjectedAssets\SupportAutoInjectedAssets;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    $this->withHeader('Accept-Language', 'fr');
    useLicence(['max_branches' => 2]);
    $this->calavi = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo', 'Calavi', 'Rue des Démos'));
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
});

it('lit un numéro WhatsApp avec l\'indicatif du pays, et seulement ainsi', function (string $typed, ?string $expected): void {
    expect(WhatsappNumber::normalize($typed))->toBe($expected);
})->with([
    ['+229 01 96 12 34 56', '+2290196123456'],
    ['00229 01-96-12-34-56', '+2290196123456'],
    ['+33 (6) 12 34 56 78', '+33612345678'],
    ['01 96 12 34 56', null],
    ['+229 abc', null],
    ['+12', null],
]);

it('enregistre le bouton principal et le WhatsApp de chaque club ; un numéro vide le retire', function (): void {
    $update = app(UpdateSiteButtons::class);
    $update->handle('offers', [$this->calavi->id => '+229 01 96 12 34 56']);

    $settings = app(Settings::class);
    expect($settings->get(SiteButtons::MAIN_ACTION))->toBe('offers')
        ->and($settings->get(SiteButtons::WHATSAPP, $this->calavi->id))->toBe('+229 01 96 12 34 56');

    $update->handle('trial', [$this->calavi->id => '  ']);
    expect(app(Settings::class)->get(SiteButtons::WHATSAPP, $this->calavi->id))->toBe('')
        ->and(app(Settings::class)->get(SiteButtons::MAIN_ACTION))->toBe('trial');
});

it('refuse un numéro sans indicatif ou un bouton inconnu, sans rien changer', function (): void {
    $update = app(UpdateSiteButtons::class);
    expect(fn () => $update->handle('trial', [$this->calavi->id => '01 96 12 34 56']))->toThrow(SiteRefused::class, 'indicatif')
        ->and(fn () => $update->handle('tout', []))->toThrow(SiteRefused::class);
    expect(app(Settings::class)->get(SiteButtons::WHATSAPP, $this->calavi->id))->toBe('');
});

it('mène « Essayer une séance » à la découverte du club, au prix affiché', function (): void {
    offerOnSale('Mensuel', OfferKind::Membership, [$this->calavi->id => '15000'], 1, DurationUnit::Month);
    offerOnSale('Séance', OfferKind::Single, [$this->calavi->id => '3000']);
    $trial = offerOnSale('Découverte', OfferKind::Trial, [$this->calavi->id => '2500'], 7, DurationUnit::Day);

    $this->get('/?lang=fr')->assertOk()
        ->assertSee('Essayer une séance · '.Money::of(2500, 'XOF')->format('fr'))
        ->assertSee(route('site.purchase', ['club' => 'cal', 'offer' => $trial->offer->public_id]));
    // La page du club propose le même bouton.
    $this->get('/clubs/cal')->assertOk()->assertSee('Essayer une séance · '.Money::of(2500, 'XOF')->format('fr'));
});

it('montre les abonnements quand la direction le choisit, ou quand aucun essai n\'est en ligne', function (): void {
    offerOnSale('Mensuel', OfferKind::Membership, [$this->calavi->id => '15000'], 1, DurationUnit::Month);
    $this->get('/')->assertOk()->assertSee('Voir les abonnements')->assertDontSee('Essayer une séance');

    offerOnSale('Séance', OfferKind::Single, [$this->calavi->id => '3000']);
    $this->get('/')->assertSee('Essayer une séance · '.Money::of(3000, 'XOF')->format('fr'));

    app(UpdateSiteButtons::class)->handle('offers');
    $this->get('/')->assertSee('Voir les abonnements')->assertDontSee('Essayer une séance');
});

it('envoie vers le choix du club quand l\'essai existe dans plusieurs clubs', function (): void {
    $fidjrosse = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo', 'Fidjrossè', 'Plage'));
    offerOnSale('Séance', OfferKind::Single, [$this->calavi->id => '3000', $fidjrosse->id => '2000']);

    $this->get('/')->assertOk()->assertSee('Essayer une séance, dès '.Money::of(2000, 'XOF')->format('fr'))->assertSee('href="#clubs"', false);
});

it('ouvre WhatsApp avec un message écrit, et fait choisir le club quand il y en a plusieurs', function (): void {
    $fidjrosse = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo', 'Fidjrossè', 'Plage'));
    $this->get('/')->assertOk()->assertDontSee('wa.me');

    app(UpdateSiteButtons::class)->handle('trial', [$this->calavi->id => '+229 01 96 12 34 56']);
    $this->get('/')->assertSee('https://wa.me/2290196123456?text=', false)->assertDontSee('id="ng-wa"', false);

    app(UpdateSiteButtons::class)->handle('trial', [$fidjrosse->id => '+229 01 52 00 00 00']);
    app()->forgetScopedInstances();
    $this->get('/')->assertSee('id="ng-wa"', false)->assertSee('Écrire à quel club ?')
        ->assertSee('wa.me/2290196123456', false)->assertSee('wa.me/2290152000000', false);

    // Sur la page d'un club, son WhatsApp seul.
    $this->get('/clubs/fid')->assertSee('wa.me/2290152000000', false)->assertDontSee('wa.me/2290196123456', false)
        ->assertSee(rawurlencode('au sujet du club Club Démo Fidjrossè'), false);
});

it('ne charge aucun script sur les pages sans formulaire', function (): void {
    $offer = offerOnSale('Mensuel', OfferKind::Membership, [$this->calavi->id => '15000'], 1, DurationUnit::Month);
    // Un test Livewire précédent du même processus laisse ce drapeau levé ; une vraie requête part de zéro.
    SupportAutoInjectedAssets::$hasRenderedAComponentThisRequest = false;
    $this->get('/')->assertOk()->assertDontSee('livewire', false);
    $this->get('/clubs/cal')->assertOk()->assertDontSee('livewire', false);
    // La page d'une offre a son formulaire : Livewire s'y charge.
    $this->get(route('site.purchase', ['club' => 'cal', 'offer' => $offer->offer->public_id]))->assertOk()->assertSee('livewire', false);
});

it('laisse la direction régler les boutons dans le Studio', function (): void {
    Livewire::actingAs($this->owner)->test(Studio::class)
        ->assertSet('mainAction', 'trial')
        ->set('mainAction', 'offers')
        ->set('whatsapp.'.$this->calavi->id, '01 96 12 34 56')
        ->call('saveButtons')
        ->assertHasErrors('whatsapp')
        ->set('whatsapp.'.$this->calavi->id, '+229 01 96 12 34 56')
        ->call('saveButtons')
        ->assertHasNoErrors()
        ->assertSee('Enregistré.');

    expect(app(Settings::class)->get(SiteButtons::WHATSAPP, $this->calavi->id))->toBe('+229 01 96 12 34 56')
        ->and(app(Settings::class)->get(SiteButtons::MAIN_ACTION))->toBe('offers');
});

it('montre sur le site la version du logo pour fond sombre', function (): void {
    Storage::fake('public');
    Livewire::actingAs($this->owner)->test(OrganizationProfile::class)->set('logo', UploadedFile::fake()->image('logo.png', 400, 120));
    $light = (string) app(Settings::class)->get('organization.logo_path');
    app()->forgetScopedInstances();
    $this->get('/')->assertSee(Storage::disk('public')->url($light));

    Livewire::actingAs($this->owner)->test(OrganizationProfile::class)->set('logoDark', UploadedFile::fake()->image('clair.png', 400, 120));
    $dark = (string) app(Settings::class)->get('organization.logo_dark_path');
    app()->forgetScopedInstances();
    expect($dark)->not->toBe('')->not->toBe($light);
    $this->get('/')->assertSee(Storage::disk('public')->url($dark))->assertDontSee(Storage::disk('public')->url($light));

    Livewire::actingAs($this->owner)->test(OrganizationProfile::class)->call('removeLogoDark');
    expect(app(Settings::class)->get('organization.logo_dark_path'))->toBe('');
    Storage::disk('public')->assertMissing($dark);
    Storage::disk('public')->assertExists($light);
});
