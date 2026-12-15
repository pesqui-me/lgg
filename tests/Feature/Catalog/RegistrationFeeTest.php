<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\SavePromotion;
use App\Modules\Catalog\Actions\SetRegistrationFee;
use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Data\PromotionInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\PromotionDiscount;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Livewire\PromotionEditor;
use App\Modules\Catalog\Livewire\RegistrationFeeSettings;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Modules\Catalog\Queries\PromotionBoard;
use App\Modules\Catalog\Queries\RegistrationFees;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->branchB = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branchA));
    $this->month = offerOnSale('Mensuel', OfferKind::Membership, [$this->branchA => '15000', $this->branchB => '12000'], 1, DurationUnit::Month);
    $this->pass = offerOnSale('Carnet', OfferKind::Pass, [$this->branchA => '20000'], 2, DurationUnit::Month, 10);
    $this->single = offerOnSale('Séance', OfferKind::Single, [$this->branchA => '2000'], public: false);
    $this->trial = offerOnSale('Découverte', OfferKind::Trial, [$this->branchA => '0'], 7, DurationUnit::Day);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function feeMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

/** @return list<PriceQuote> */
function feeQuotes(int $branchId, array $durations, ?int $personId = null): array
{
    return array_map(fn ($d) => app(Offers::class)->quote($d->public_id, $branchId, $personId), $durations);
}

it('garde les frais d\'inscription coupés au départ, puis les règle par succursale', function (): void {
    $fees = app(RegistrationFees::class);
    expect($fees->forBranch($this->branchA))->toBeNull()
        ->and($fees->anyOn())->toBeFalse();

    $amount = app(SetRegistrationFee::class)->handle($this->branchA, true, '5 000', $this->owner->id);
    expect($amount?->amountMinor)->toBe(5000)
        ->and($fees->forBranch($this->branchA)?->amountMinor)->toBe(5000)
        ->and($fees->forBranch($this->branchB))->toBeNull()
        ->and($fees->anyOn())->toBeTrue();

    // Coupés : plus rien n'est demandé, le montant est gardé pour la prochaine fois.
    app(SetRegistrationFee::class)->handle($this->branchA, false, by: $this->owner->id);
    expect($fees->forBranch($this->branchA))->toBeNull()
        ->and($fees->savedAmount($this->branchA)?->amountMinor)->toBe(5000)
        ->and(app(Settings::class)->get(RegistrationFees::AMOUNT, $this->branchA))->toBe(5000);

    app(SetRegistrationFee::class)->handle($this->branchA, true);
    expect($fees->forBranch($this->branchA)?->amountMinor)->toBe(5000);
});

it('refuse d\'activer des frais sans montant lisible', function (): void {
    expect(fn () => app(SetRegistrationFee::class)->handle($this->branchA, true))->toThrow(InvalidOffer::class, 'Saisissez le montant des frais d\'inscription.')
        ->and(fn () => app(SetRegistrationFee::class)->handle($this->branchA, true, 'cinq mille'))->toThrow(InvalidOffer::class, 'Montant illisible')
        ->and(fn () => app(SetRegistrationFee::class)->handle($this->branchA, true, '0'))->toThrow(InvalidOffer::class, 'Saisissez le montant');
    expect(app(RegistrationFees::class)->forBranch($this->branchA))->toBeNull();
});

it('compte les frais pour un abonnement ou un carnet, jamais pour une découverte ou une séance seule', function (): void {
    app(SetRegistrationFee::class)->handle($this->branchA, true, '5000');
    $offers = app(Offers::class);

    $fee = $offers->registrationFee($this->branchA, feeQuotes($this->branchA, [$this->month]), 'fr');
    expect($fee?->amount->amountMinor)->toBe(5000)
        ->and($fee?->due()->amountMinor)->toBe(5000)
        ->and($fee?->label)->toBe('Frais d\'inscription')
        ->and($fee?->isOffered())->toBeFalse()
        ->and($offers->registrationFee($this->branchA, feeQuotes($this->branchA, [$this->pass]))?->amount->amountMinor)->toBe(5000)
        ->and($offers->registrationFee($this->branchA, feeQuotes($this->branchA, [$this->single, $this->trial])))->toBeNull()
        ->and($offers->registrationFee($this->branchA, []))->toBeNull()
        // Fidjrossè n'en demande pas.
        ->and($offers->registrationFee($this->branchB, feeQuotes($this->branchB, [$this->month])))->toBeNull();
});

it('les offre quand la promotion retenue sur la vente les offre', function (): void {
    app(SetRegistrationFee::class)->handle($this->branchA, true, '5000');
    $promo = app(SavePromotion::class)->handle(new PromotionInput(['fr' => 'Bienvenue'], [$this->month->public_id], PromotionDiscount::Percent, '10', '2026-12-01', '2026-12-31', PromotionAudience::NewClients, [$this->branchA], waivesFee: true));
    expect($promo->waives_fee)->toBeTrue();
    // Une promotion « nouveaux clients » : elle vaut pour un client qui n'a jamais eu d'abonnement.
    $newcomer = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01'))->id;

    $fee = app(Offers::class)->registrationFee($this->branchA, feeQuotes($this->branchA, [$this->month], $newcomer), 'fr');
    expect($fee?->isOffered())->toBeTrue()
        ->and($fee?->promotion)->toBe($promo->public_id)
        ->and($fee?->due()->amountMinor)->toBe(0)
        ->and($fee?->amount->amountMinor)->toBe(5000)
        ->and($fee?->offeredLabel)->toBe('Offerts · Bienvenue')
        ->and($fee?->offeredBy)->toBe('Bienvenue');

    // Le carnet n'est pas dans la promotion : ses frais restent dus.
    expect(app(Offers::class)->registrationFee($this->branchA, feeQuotes($this->branchA, [$this->pass], $newcomer))?->isOffered())->toBeFalse()
        // Sans fiche, la promotion « nouveaux clients » n'est pas retenue au comptoir : les frais restent dus.
        ->and(app(Offers::class)->registrationFee($this->branchA, feeQuotes($this->branchA, [$this->month]))?->isOffered())->toBeFalse();
});

it('laisse la direction régler les frais de chaque succursale, et pas le gérant', function (): void {
    $this->actingAs($this->owner)->get(route('settings.registration-fee'))->assertOk()
        ->assertSee('Frais d\'inscription')
        ->assertSee('Club Démo Calavi')
        ->assertSee('Club Démo Fidjrossè')
        ->assertSee('Aucuns frais : un nouveau client paie seulement son offre.');

    $this->actingAs($this->manager)->get(route('settings.registration-fee'))->assertForbidden();
});

it('demande le montant avant d\'activer, puis montre le reçu d\'un nouveau client', function (): void {
    $this->actingAs($this->owner);
    $page = Livewire::test(RegistrationFeeSettings::class)
        ->call('toggle', $this->branchA)
        ->assertSet('opening', $this->branchA)
        ->assertSee('Saisissez le montant, puis activez.')
        ->assertSeeHtml('id="fee-amount-'.$this->branchA.'"');
    expect(app(RegistrationFees::class)->forBranch($this->branchA))->toBeNull();

    $page->set('amounts.'.$this->branchA, 'abc')->call('save', $this->branchA)
        ->assertSet('errorBranch', $this->branchA)
        ->assertSee('Montant illisible');

    $page->set('amounts.'.$this->branchA, '5000')->call('save', $this->branchA)
        ->assertSet('opening', null)
        ->assertSee('Club Démo Calavi : un nouveau client paie maintenant '.feeMoney(5000).' de frais d\'inscription.')
        ->assertSee('Un nouveau client paie '.feeMoney(5000).' en plus de son premier abonnement ou carnet.')
        // Le reçu d'exemple : l'abonnement le moins cher, les frais, le total.
        ->assertSee('Mensuel · 1 mois')
        ->assertSee(feeMoney(20000));
    expect(app(RegistrationFees::class)->forBranch($this->branchA)?->amountMinor)->toBe(5000);

    $page->call('toggle', $this->branchA)
        ->assertSee('Club Démo Calavi : plus de frais d\'inscription. Le montant est gardé pour la prochaine fois.');
    expect(app(RegistrationFees::class)->forBranch($this->branchA))->toBeNull();

    // Le montant connu : réactiver se fait d'un geste.
    $page->call('toggle', $this->branchA)->assertSet('opening', null);
    expect(app(RegistrationFees::class)->forBranch($this->branchA)?->amountMinor)->toBe(5000);
});

it('montre les frais dans les règles d\'un abonnement, pas d\'une séance', function (): void {
    $this->actingAs($this->owner);
    $offer = $this->month->offer;
    $this->get(route('catalog.offers.show', ['offer' => $offer->public_id, 'onglet' => 'regles']))->assertOk()
        ->assertSee('Frais d\'inscription')
        ->assertSee('Aucun')
        ->assertSee('Réglage de la direction, succursale par succursale.')
        ->assertSee('Régler les frais d\'inscription');

    app(SetRegistrationFee::class)->handle($this->branchA, true, '5000');
    $this->get(route('catalog.offers.show', ['offer' => $offer->public_id, 'onglet' => 'regles']))
        ->assertSee('Club Démo Calavi : '.feeMoney(5000).' · Club Démo Fidjrossè : aucun')
        ->assertSee('Payés une fois par un nouveau client, avec son premier abonnement ou carnet.');

    $this->get(route('catalog.offers.show', ['offer' => $this->single->offer->public_id, 'onglet' => 'regles']))
        ->assertDontSee('Frais d\'inscription');

    // Le gérant voit le montant de sa succursale, sans lien vers le réglage.
    $this->actingAs($this->manager)->get(route('catalog.offers.show', ['offer' => $offer->public_id, 'onglet' => 'regles']))
        ->assertSee(feeMoney(5000))
        ->assertDontSee('Régler les frais d\'inscription');
});

it('propose d\'offrir les frais dans une promotion quand une succursale en demande', function (): void {
    $this->actingAs($this->owner);
    Livewire::test(PromotionEditor::class)->assertDontSee('Offrir les frais d\'inscription');

    app(SetRegistrationFee::class)->handle($this->branchA, true, '5000');
    Livewire::test(PromotionEditor::class)
        ->assertSee('Offrir les frais d\'inscription')
        ->set('name', 'Rentrée')
        ->set('durations', [$this->month->public_id])
        ->set('value', '10')
        ->set('waivesFee', true)
        ->assertSee('frais d\'inscription offerts')
        ->call('save')
        ->assertSet('done', true);

    $promo = OfferPromotion::query()->sole();
    expect($promo->waives_fee)->toBeTrue();
    Livewire::test(PromotionEditor::class, ['promotion' => $promo])->assertSet('waivesFee', true);
    // La ligne de la promotion dans la liste le dit aussi.
    expect(app(PromotionBoard::class)->row($promo->loadCount('uses')->load('durations.offer'), '2026-12-15', 'fr')['line'])->toContain('frais d\'inscription offerts');
});
