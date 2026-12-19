<?php

declare(strict_types=1);

use App\Modules\Access\Actions\AdmitGuest;
use App\Modules\Access\Actions\CancelGuest;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Livewire\AccessSettings;
use App\Modules\Access\Models\Guest;
use App\Modules\Access\Models\Passage;
use App\Modules\Catalog\Actions\SetOfferAccess;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Enums\ClientSource;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Livewire\Renewals;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\Livewire\Scan;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 3]);
    app()->setLocale('fr');
    // Vendredi 18 décembre 2026, 10 h 42 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-18 09:42:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->cal => '15000', $this->fid => '15000'], 1, DurationUnit::Month);
    $this->basic = offerOnSale('Essentiel', OfferKind::Membership, [$this->cal => '10000'], 1, DurationUnit::Month);
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->cal));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    app(BranchContext::class)->set($this->cal);
    app(SetOfferAccess::class)->handle(guestOffer($this->monthly), [], 0, $this->director->id, 2);
    $this->member = guestMember('Rose', $this->monthly);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function guestOffer(OfferDuration $duration): Offer
{
    return Offer::query()->findOrFail($duration->offer_id);
}

function guestMember(string $first, OfferDuration $duration): Person
{
    static $n = 10;
    $n++;
    $person = app(RegisterClient::class)->handle(new ClientInput($first, 'Démo', '+229 01 97 00 08 '.str_pad((string) $n, 2, '0', STR_PAD_LEFT)));
    app(GrantEntitlement::class)->handle(new GrantInput($person->id, $duration->public_id, app(BranchContext::class)->id() ?? 0, CarbonImmutable::parse('2026-12-10')));

    return $person;
}

function admit(int $memberId, int $branchId, string $first = 'Kofi', string $phone = '+229 01 66 00 11 22'): Guest
{
    return app(AdmitGuest::class)->handle($memberId, $branchId, $first, 'Invité', $phone, EntrySource::Desk);
}

it('lit les invités inclus de la formule et les note sur la fiche d’offre', function (): void {
    $check = app(ClientAccess::class)->for([$this->member->id], $this->cal)[$this->member->id];
    expect($check->guests)->toBe(2)
        ->and(guestOffer($this->monthly)->guests_per_month)->toBe(2);

    expect(fn () => app(SetOfferAccess::class)->handle(guestOffer($this->monthly), [], 0, $this->director->id, 11))
        ->toThrow(InvalidOffer::class);
});

it('fait entrer un invité : fiche « Amené par », passage au journal, rien de décompté', function (): void {
    $guest = admit($this->member->id, $this->cal);

    $person = Person::query()->withoutGlobalScopes()->findOrFail($guest->guest_id);
    expect($person->first_name)->toBe('Kofi')
        ->and($person->referrer_id)->toBe($this->member->id)
        ->and($person->source)->toBe(ClientSource::Friend);
    $passage = Passage::query()->findOrFail($guest->passage_id);
    expect($passage->reason)->toBe('guest')
        ->and($passage->person_id)->toBe($person->id);

    // Un invité déjà connu est retrouvé par son téléphone, pas recréé.
    $again = admit($this->member->id, $this->cal, 'Kofi', '01 66 00 11 22');
    expect($again->guest_id)->toBe($person->id)
        ->and(Person::query()->withoutGlobalScopes()->where('first_name', 'Kofi')->count())->toBe(1);
});

it('compte les invités du mois, toutes salles, et refuse au-delà ; annuler rend la place', function (): void {
    // Rose a droit à des visites dans l'autre salle : ses invités y comptent aussi.
    app(SetOfferAccess::class)->handle(guestOffer($this->monthly), [], 2, $this->director->id, 2);
    admit($this->member->id, $this->cal, 'Kofi', '+229 01 66 00 11 22');
    app(BranchContext::class)->set($this->fid);
    $second = admit($this->member->id, $this->fid, 'Ama', '+229 01 66 00 33 44');

    expect(fn () => admit($this->member->id, $this->fid, 'Yao', '+229 01 66 00 55 66'))
        ->toThrow(AccessRefused::class, 'Les 2 invités du mois sont déjà venus');

    app(CancelGuest::class)->handle($second);
    expect(Passage::query()->withoutGlobalScopes()->findOrFail($second->passage_id)->cancelled_at)->not->toBeNull();
    expect(fn () => app(CancelGuest::class)->handle($second->refresh()))->toThrow(AccessRefused::class);
    admit($this->member->id, $this->fid, 'Yao', '+229 01 66 00 55 66');

    // Le mois d'après, le compteur repart.
    CarbonImmutable::setTestNow('2027-01-02 09:00:00');
    app(GrantEntitlement::class)->handle(new GrantInput($this->member->id, $this->monthly->public_id, $this->fid, CarbonImmutable::parse('2027-01-01')));
    expect(admit($this->member->id, $this->fid, 'Efua', '+229 01 66 00 77 88'))->toBeInstanceOf(Guest::class);
});

it('refuse sans invité inclus, sans droit actif, ou sans nom ni téléphone', function (): void {
    $other = guestMember('Paul', $this->basic);
    expect(fn () => admit($other->id, $this->cal))->toThrow(AccessRefused::class, 'n\'inclut pas d\'invité');

    $nobody = app(RegisterClient::class)->handle(new ClientInput('Léa', 'Démo', '+229 01 97 00 09 11'));
    expect(fn () => admit($nobody->id, $this->cal))->toThrow(AccessRefused::class);

    expect(fn () => admit($this->member->id, $this->cal, 'K'))->toThrow(AccessRefused::class, 'au moins 2 lettres')
        ->and(fn () => admit($this->member->id, $this->cal, 'Kofi', '0166'))->toThrow(AccessRefused::class, 'pour le relancer')
        ->and(Guest::query()->count())->toBe(0);
});

it('au scan : entrer avec un invité, puis annuler l’invité', function (): void {
    $page = Livewire::actingAs($this->reception)->test(Scan::class)
        ->call('scan', $this->member->code)
        ->assertSee('Entrer avec un invité')
        ->call('openGuest')
        ->assertSee('Encore 2 invités sur 2 en décembre')
        ->set('guestFirst', 'Kofi')
        ->set('guestPhone', '12')
        ->call('confirmGuest')
        ->assertSee('Le téléphone de l\'invité, pour le relancer.')
        ->set('guestLast', 'Invité')
        ->set('guestPhone', '+229 01 66 00 11 22')
        ->call('confirmGuest')
        ->assertSee('Entrée avec un invité : Kofi Invité')
        ->assertSee('Invité 1 sur 2 ce mois.')
        ->assertSee('Annuler l\'invité');
    expect(Guest::query()->sole()->member_id)->toBe($this->member->id);

    $page->call('undoGuest')->assertSee('Invité annulé : Kofi Invité');
    expect(Guest::query()->sole()->cancelled_at)->not->toBeNull();

    // Formule sans invité : pas de bouton.
    $paul = guestMember('Paul', $this->basic);
    Livewire::actingAs($this->reception)->test(Scan::class)
        ->call('scan', $paul->code)
        ->assertDontSee('Entrer avec un invité');
});

it('liste les invités à relancer dans Relances › Invités, sauf ceux qui ont acheté', function (): void {
    $kofi = admit($this->member->id, $this->cal, 'Kofi', '+229 01 66 00 11 22');
    admit($this->member->id, $this->cal, 'Ama', '+229 01 66 00 33 44');
    app(GrantEntitlement::class)->handle(new GrantInput($kofi->guest_id, $this->basic->public_id, $this->cal, CarbonImmutable::parse('2026-12-18')));

    Livewire::actingAs($this->reception)->test(Renewals::class)
        ->set('tab', 'invites')
        ->assertSee('Ama Invité')
        ->assertSee('avec Rose Démo')
        ->assertSee('Vendre une offre')
        ->assertDontSee('Kofi Invité');
});

it('règle les invités par formule dans Réglages › Accès', function (): void {
    Livewire::actingAs($this->director)->test(AccessSettings::class)
        ->assertSee('Invités')
        ->call('editOffer', guestOffer($this->basic)->public_id)
        ->set('guests', 3)
        ->call('saveOffer')
        ->assertSee('3 par mois');
    expect(guestOffer($this->basic)->refresh()->guests_per_month)->toBe(3);
});
