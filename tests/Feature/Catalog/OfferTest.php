<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\ArchiveOffer;
use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\GenerateOfferCodes;
use App\Modules\Catalog\Actions\PublishOffer;
use App\Modules\Catalog\Actions\RestoreOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Actions\UpdateOffer;
use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Events\OfferPriceChanged;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Entitlements\Events\EntitlementGranted;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use App\Support\Branches\OutsideCurrentBranch;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->branchB = app(CreateBranch::class)->handle(new NewBranch('B', 'Club Démo B', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branchA));
    $this->cashier = app(InviteStaff::class)->handle(new NewStaff('Caisse Démo', 'caisse@example.test', Role::Cashier, $this->branchA));
});

/**
 * « Illimité » en 1, 3 et 12 mois, en vente dans la succursale A.
 *
 * @param  array<int, array<int, string>>  $prices  durée (mois) => [succursale => montant]
 */
function catalogUnlimited(object $test, string $name = 'Illimité', array $prices = [], OfferStatus $status = OfferStatus::OnSale): Offer
{
    $prices += [1 => [$test->branchA => '15000'], 3 => [$test->branchA => '40500'], 12 => [$test->branchA => '144000']];
    $durations = [];
    foreach ($prices as $months => $byBranch) {
        $durations[] = new DurationInput($months, DurationUnit::Month, prices: $byBranch);
    }

    return app(CreateOffer::class)->handle(new OfferInput(['fr' => $name, 'en' => 'Unlimited'], OfferKind::Membership, $durations, status: $status));
}

/** Montant tel que l'écran l'affiche (espaces insécables compris). */
function catalogMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

/** @return list<string> */
function catalogCodes(Offer $offer): array
{
    return $offer->durations()->pluck('code')->all();
}

it('crée une offre en plusieurs durées, avec des codes tirés du nom', function (): void {
    $offer = catalogUnlimited($this);

    expect($offer->code)->toBe('ILLIMITE')
        ->and(catalogCodes($offer))->toBe(['ILLIMITE', 'ILLIMITE-3M', 'ILLIMITE-12M'])
        ->and($offer->refresh()->name->in('en'))->toBe('Unlimited')
        ->and($offer->status)->toBe(OfferStatus::OnSale)
        ->and($offer->code_locked_at)->toBeNull()
        ->and(OfferPrice::query()->withoutGlobalScope('branch')->count())->toBe(3);
});

it('range les durées de la plus courte à la plus longue', function (): void {
    $offer = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Carnet'], OfferKind::Pass, [
        new DurationInput(2, DurationUnit::Month, 20, [$this->branchA => '30000']),
        new DurationInput(2, DurationUnit::Month, 5, [$this->branchA => '9000']),
        new DurationInput(2, DurationUnit::Month, 10, [$this->branchA => '17000']),
    ]));

    expect(catalogCodes($offer))->toBe(['CARNET-5', 'CARNET-10', 'CARNET-20']);
});

it('tire des codes lisibles du nom, sans accents ni signes', function (): void {
    expect(GenerateOfferCodes::base('Cardio & cours'))->toBe('CARDIO-COURS')
        ->and(GenerateOfferCodes::base('  Séance à l\'unité '))->toBe('SEANCE-A-L-UNITE')
        ->and(GenerateOfferCodes::base('Abonnement musculation et cardio du matin'))->toBe('ABONNEMENT-MUSCULATION-E')
        ->and(GenerateOfferCodes::base('***'))->toBe('OFFRE')
        ->and(GenerateOfferCodes::suffix(OfferKind::Membership, 1, DurationUnit::Month, null))->toBe('')
        ->and(GenerateOfferCodes::suffix(OfferKind::Membership, 2, DurationUnit::Week, null))->toBe('-2W')
        ->and(GenerateOfferCodes::suffix(OfferKind::Membership, 1, DurationUnit::Year, null))->toBe('-1Y')
        ->and(GenerateOfferCodes::suffix(OfferKind::Pass, 2, DurationUnit::Month, 10))->toBe('-10')
        ->and(GenerateOfferCodes::suffix(OfferKind::Trial, 1, DurationUnit::Week, null))->toBe('');
});

it('ajoute -2 quand le code est déjà pris, même par une offre archivée', function (): void {
    $first = catalogUnlimited($this);
    app(ArchiveOffer::class)->handle($first);

    $second = catalogUnlimited($this);

    expect($second->code)->toBe('ILLIMITE-2')
        ->and(catalogCodes($second))->toBe(['ILLIMITE-2', 'ILLIMITE-2-3M', 'ILLIMITE-2-12M']);
});

it('refuse une offre mal remplie', function (OfferInput $input, string $field): void {
    try {
        app(CreateOffer::class)->handle($input);
        $this->fail('Offre acceptée à tort');
    } catch (InvalidOffer $e) {
        expect($e->field)->toStartWith($field);
    }
})->with([
    'sans nom' => [new OfferInput(['fr' => '  '], OfferKind::Single, [new DurationInput]), 'name'],
    'sans durée' => [new OfferInput(['fr' => 'A'], OfferKind::Membership, []), 'durations'],
    'abonnement sans longueur' => [new OfferInput(['fr' => 'A'], OfferKind::Membership, [new DurationInput]), 'durations'],
    'carnet sans séances' => [new OfferInput(['fr' => 'C'], OfferKind::Pass, [new DurationInput(2, DurationUnit::Month)]), 'durations'],
    'carnet sans validité' => [new OfferInput(['fr' => 'C'], OfferKind::Pass, [new DurationInput(sessions: 10)]), 'durations'],
    'deux fois la même durée' => [new OfferInput(['fr' => 'A'], OfferKind::Membership, [new DurationInput(3, DurationUnit::Month), new DurationInput(3, DurationUnit::Month)], status: OfferStatus::Draft), 'durations'],
    'deux prix pour une séance' => [new OfferInput(['fr' => 'S'], OfferKind::Single, [new DurationInput, new DurationInput]), 'durations'],
    'accroche trop longue' => [new OfferInput(['fr' => 'S'], OfferKind::Single, [new DurationInput], ['fr' => str_repeat('x', 81)]), 'description'],
]);

it('ne garde ni durée ni séances pour une séance unique', function (): void {
    $offer = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Séance'], OfferKind::Single, [new DurationInput(3, DurationUnit::Month, 5, [$this->branchA => '2500'])]));
    $duration = $offer->durations()->firstOrFail();

    expect($duration->code)->toBe('SEANCE')
        ->and($duration->duration_value)->toBeNull()
        ->and($duration->sessions)->toBeNull();
});

it('met une découverte sur le site si on le choisit, et une pause seulement pour un abonnement', function (): void {
    $trial = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Semaine découverte'], OfferKind::Trial, [new DurationInput(1, DurationUnit::Week, prices: [$this->branchA => '0'])], isPublic: true));
    $pass = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Carnet'], OfferKind::Pass, [new DurationInput(2, DurationUnit::Month, 10, [$this->branchA => '17000'])], allowPause: true));

    expect($trial->is_public)->toBeTrue()
        ->and($trial->code)->toBe('SEMAINE-DECOUVERTE')
        ->and($pass->allow_pause)->toBeFalse()
        ->and(app(Offers::class)->publicForBranch($this->branchA))->toHaveCount(2)
        ->and(app(Offers::class)->forBranch($this->branchA))->toHaveCount(2);
});

it('met en vente seulement une offre qui a un prix ; sinon elle reste en brouillon', function (): void {
    expect(fn () => app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Sans prix'], OfferKind::Single, [new DurationInput])))
        ->toThrow(InvalidOffer::class, 'Donnez au moins un prix');

    $draft = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Sans prix'], OfferKind::Single, [new DurationInput], status: OfferStatus::Draft));
    expect($draft->status)->toBe(OfferStatus::Draft)
        ->and(fn () => app(PublishOffer::class)->handle($draft))->toThrow(InvalidOffer::class)
        ->and($draft->refresh()->status)->toBe(OfferStatus::Draft);

    app(SetOfferPrice::class)->handle($draft->durations()->firstOrFail(), $this->branchA, '2000');
    app(PublishOffer::class)->handle($draft);
    expect($draft->refresh()->status)->toBe(OfferStatus::OnSale);
});

it('fixe un prix par succursale dans la devise de l\'organisation et ne prévient la direction que d\'un vrai changement', function (): void {
    Event::fake([OfferPriceChanged::class]);
    $offer = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Mensuel'], OfferKind::Membership, [new DurationInput(1, DurationUnit::Month)], status: OfferStatus::Draft));
    $duration = $offer->durations()->firstOrFail();

    $price = app(SetOfferPrice::class)->handle($duration, $this->branchA, '15 000');
    expect($price?->price->amountMinor)->toBe(15000)->and($price?->price->currency->code)->toBe('XOF');

    // Brouillon : rien n'est encore vendu, personne n'est prévenu.
    app(SetOfferPrice::class)->handle($duration, $this->branchA, '16000');
    app(PublishOffer::class)->handle($offer);
    // Même prix, ou premier prix d'une autre succursale : pas un changement.
    app(SetOfferPrice::class)->handle($duration, $this->branchA, '16000');
    app(SetOfferPrice::class)->handle($duration, $this->branchA, '18000');
    Event::assertDispatchedTimes(OfferPriceChanged::class, 1);
    Event::assertDispatched(OfferPriceChanged::class, fn (OfferPriceChanged $e): bool => $e->code === 'MENSUEL' && $e->name === 'Mensuel · 1 mois'
        && $e->previousMinor === 16000 && $e->amountMinor === 18000);

    expect(fn () => app(SetOfferPrice::class)->handle($duration, $this->branchA, 'beaucoup'))->toThrow(InvalidOffer::class);

    app(SetOfferPrice::class)->handle($duration, $this->branchA, '');
    expect(OfferPrice::query()->count())->toBe(0);
});

it('interdit d\'écrire seul le prix d\'une autre succursale que la succursale courante', function (): void {
    $duration = catalogUnlimited($this)->durations()->firstOrFail();
    app(BranchContext::class)->set($this->branchA);

    app(SetOfferPrice::class)->handle($duration, $this->branchB, '20000');
})->throws(OutsideCurrentBranch::class);

it('laisse la direction régler les prix de toutes les succursales, quelle que soit celle affichée', function (): void {
    app(BranchContext::class)->set($this->branchA);
    catalogUnlimited($this, prices: [1 => [$this->branchA => '15000', $this->branchB => '17000']]);

    expect(OfferPrice::query()->withoutGlobalScope('branch')->where('branch_id', $this->branchB)->value('amount_minor'))->toBe(17000)
        ->and(app(BranchContext::class)->id())->toBe($this->branchA);
});

it('donne aux autres modules chaque durée en vente, avec son libellé complet', function (): void {
    $offer = catalogUnlimited($this, prices: [3 => [$this->branchA => '40500', $this->branchB => '45900']]);
    $hidden = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Privé'], OfferKind::Single, [new DurationInput(prices: [$this->branchA => '1000'])], isPublic: false));
    $draft = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Brouillon'], OfferKind::Single, [new DurationInput(prices: [$this->branchA => '1000'])], status: OfferStatus::Draft));
    $archived = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Vieux'], OfferKind::Single, [new DurationInput(prices: [$this->branchA => '1000'])]));
    app(ArchiveOffer::class)->handle($archived);

    // Même depuis une autre succursale courante, le contrat lit la succursale demandée.
    app(BranchContext::class)->set($this->branchB);
    $public = app(Offers::class)->publicForBranch($this->branchA, 'fr');
    $all = app(Offers::class)->forBranch($this->branchA, 'fr');
    $three = $public[1];

    expect(array_map(fn ($s): string => $s->code, $public))->toBe(['ILLIMITE', 'ILLIMITE-3M', 'ILLIMITE-12M'])
        ->and(array_map(fn ($s): string => $s->code, $all))->toBe(['ILLIMITE', 'ILLIMITE-3M', 'ILLIMITE-12M', 'PRIVE'])
        ->and($three->name)->toBe('Illimité · 3 mois')
        ->and($three->offerName)->toBe('Illimité')
        ->and($three->durationLabel)->toBe('3 mois')
        ->and($three->offerPublicId)->toBe($offer->public_id)
        ->and($three->allowPause)->toBeTrue()
        ->and($three->price->amountMinor)->toBe(40500)
        ->and(app(Offers::class)->publicForBranch($this->branchA, 'en')[1]->name)->toBe('Unlimited · 3 months')
        ->and(app(Offers::class)->find($three->publicId, $this->branchB)?->price->amountMinor)->toBe(45900)
        ->and(app(Offers::class)->findByCode('illimite-3m ', $this->branchA)?->publicId)->toBe($three->publicId)
        ->and(app(Offers::class)->find($draft->durations()->firstOrFail()->public_id, $this->branchA))->toBeNull()
        ->and(app(Offers::class)->findByCode('ILLIMITE-12M', $this->branchB))->toBeNull();
});

it('fait suivre le code au nom tant que rien n\'est vendu, puis le fige à la première vente', function (): void {
    $offer = catalogUnlimited($this, 'Illimte');
    $input = fn (string $name, array $months): OfferInput => new OfferInput(
        ['fr' => $name],
        OfferKind::Membership,
        array_map(fn (int $m): DurationInput => new DurationInput($m, DurationUnit::Month, prices: [$this->branchA => (string) (15000 * $m)], publicId: $offer->durations()->get()->first(fn (OfferDuration $d): bool => $d->duration_value === $m)?->public_id), $months),
    );

    app(UpdateOffer::class)->handle($offer, $input('Illimité', [1, 3, 12]));
    expect($offer->refresh()->code)->toBe('ILLIMITE')
        ->and(catalogCodes($offer))->toBe(['ILLIMITE', 'ILLIMITE-3M', 'ILLIMITE-12M']);

    // Une durée jamais vendue disparaît pour de bon.
    app(UpdateOffer::class)->handle($offer, $input('Illimité', [1, 3]));
    expect(OfferDuration::withTrashed()->where('offer_id', $offer->id)->count())->toBe(2);

    $sold = $offer->durations()->firstOrFail();
    event(new EntitlementGranted(1, 1, $this->branchA, $sold->public_id, $sold->code));
    expect($offer->refresh()->code_locked_at)->not->toBeNull();

    app(UpdateOffer::class)->handle($offer, $input('Illimité tout compris', [1, 3, 6]));
    expect($offer->refresh()->code)->toBe('ILLIMITE')
        ->and($offer->name->in('fr'))->toBe('Illimité tout compris')
        ->and(catalogCodes($offer))->toBe(['ILLIMITE', 'ILLIMITE-3M', 'ILLIMITE-6M']);

    // Une durée vendue retirée est archivée, puis revient avec son code et son identifiant.
    $three = $offer->durations()->where('code', 'ILLIMITE-3M')->firstOrFail();
    app(UpdateOffer::class)->handle($offer, $input('Illimité tout compris', [1, 6]));
    expect(OfferDuration::onlyTrashed()->where('offer_id', $offer->id)->pluck('code')->all())->toBe(['ILLIMITE-3M']);
    app(UpdateOffer::class)->handle($offer, $input('Illimité tout compris', [1, 3, 6]));
    expect($offer->durations()->where('code', 'ILLIMITE-3M')->value('public_id'))->toBe($three->public_id);

    $changed = new OfferInput(['fr' => 'Illimité'], OfferKind::Membership, [new DurationInput(2, DurationUnit::Month, prices: [$this->branchA => '1'], publicId: $sold->public_id)]);
    expect(fn () => app(UpdateOffer::class)->handle($offer, $changed))->toThrow(InvalidOffer::class, 'ILLIMITE est déjà vendue');
    $kind = new OfferInput(['fr' => 'Illimité'], OfferKind::Trial, [new DurationInput(1, DurationUnit::Week, prices: [$this->branchA => '1'])]);
    expect(fn () => app(UpdateOffer::class)->handle($offer, $kind))->toThrow(InvalidOffer::class);
});

it('archive puis remet en vente une offre', function (): void {
    $offer = catalogUnlimited($this);
    app(ArchiveOffer::class)->handle($offer);
    expect(Offer::query()->count())->toBe(0)
        ->and(app(Offers::class)->forBranch($this->branchA))->toBe([]);

    app(RestoreOffer::class)->handle(Offer::onlyTrashed()->firstOrFail());
    expect(app(Offers::class)->forBranch($this->branchA))->toHaveCount(3);
});

it('ouvre les offres à la direction et aux gérants, la création à la direction seule', function (): void {
    $offer = catalogUnlimited($this);

    $this->actingAs($this->owner)->get(route('catalog.offers'))->assertOk();
    $this->actingAs($this->owner)->get(route('catalog.offers.create'))->assertOk();
    $this->actingAs($this->manager)->get(route('catalog.offers'))->assertOk()->assertSee('Illimité');
    $this->actingAs($this->cashier)->get(route('catalog.offers'))->assertForbidden();
    $this->actingAs($this->manager)->get(route('catalog.offers.create'))->assertForbidden();
    $this->actingAs($this->manager)->get(route('catalog.offers.edit', $offer->public_id))->assertForbidden();
});

it('crée un abonnement en trois étapes depuis l\'assistant', function (): void {
    Livewire::actingAs($this->owner)->test('catalog.offer-wizard')
        ->assertSee('Que vendez-vous ?')
        ->call('chooseKind', 'membership')
        ->assertSet('step', 2)
        ->call('next')
        ->assertSet('step', 2)
        ->assertSee('Donnez un nom à l\'offre.')
        ->set('name', 'Illimité')
        ->assertSee('ILLIMITE-3M')
        ->set('rows.0.prices.all', '15000')
        ->set('rows.1.prices.all', '40 500')
        ->assertSee('soit '.catalogMoney(13500).' par mois · −10 %')
        ->call('next')
        ->assertSet('step', 3)
        ->set('description', 'Tout le club, à toute heure')
        ->call('save', 'sale')
        ->assertSet('step', 4)
        ->assertSee('Illimité est en vente');

    $offer = Offer::query()->firstOrFail();
    expect($offer->status)->toBe(OfferStatus::OnSale)
        ->and($offer->description->in('fr'))->toBe('Tout le club, à toute heure')
        ->and(catalogCodes($offer))->toBe(['ILLIMITE', 'ILLIMITE-3M'])
        ->and((int) OfferPrice::query()->withoutGlobalScope('branch')->where('branch_id', $this->branchB)->sum('amount_minor'))->toBe(55500);
});

it('règle un prix par succursale et retire une succursale de la vente', function (): void {
    Livewire::actingAs($this->owner)->test('catalog.offer-wizard')
        ->call('chooseKind', 'pass')
        ->set('name', 'Carnet')
        ->set('rows.1.prices.all', '17000')
        ->call('toggleSamePrice')
        ->assertSet('rows.1.prices.b'.$this->branchB, '17000')
        ->set('rows.1.prices.b'.$this->branchB, '19000')
        ->call('next')
        ->call('toggleBranch', $this->branchB)
        ->assertSet('branches', [$this->branchA])
        // La dernière succursale reste : une offre se vend au moins quelque part.
        ->call('toggleBranch', $this->branchA)
        ->assertSet('branches', [$this->branchA])
        ->call('toggleBranch', $this->branchB)
        ->assertSet('branches', [$this->branchA, $this->branchB])
        ->call('save', 'sale')
        ->assertSet('step', 4);

    $prices = OfferPrice::query()->withoutGlobalScope('branch')->pluck('amount_minor', 'branch_id');
    expect($prices->all())->toBe([$this->branchA => 17000, $this->branchB => 19000])
        ->and(catalogCodes(Offer::query()->firstOrFail()))->toBe(['CARNET-10'])
        ->and(Offer::query()->firstOrFail()->durations()->value('duration_value'))->toBe(2);
});

it('garde en brouillon une offre sans prix, puis la met en vente depuis la liste', function (): void {
    Livewire::actingAs($this->owner)->test('catalog.offer-wizard')
        ->call('chooseKind', 'single')
        ->set('name', 'Séance')
        ->call('next')
        ->call('save', 'sale')
        ->assertSet('step', 2)
        ->assertSee('Donnez au moins un prix')
        ->call('next')
        ->call('save', 'draft')
        ->assertSee('Séance est en brouillon');

    $offer = Offer::query()->firstOrFail();
    Livewire::actingAs($this->owner)->test('catalog.offer-list')
        ->assertSee('Brouillon')
        ->call('publish', $offer->public_id)
        ->assertSee('Donnez au moins un prix');
});

it('reprend une offre existante sous un autre nom', function (): void {
    $model = catalogUnlimited($this);

    Livewire::actingAs($this->owner)->test('catalog.offer-wizard')
        ->call('copyFrom', $model->public_id)
        ->assertSet('step', 2)
        ->assertSet('name', '')
        ->assertSet('rows.0.prices.all', '15000')
        ->set('name', 'Illimité étudiant')
        ->call('next')
        ->call('save', 'sale')
        ->assertSet('step', 4);

    $copy = Offer::query()->where('code', 'ILLIMITE-ETUDIANT')->firstOrFail();
    expect(catalogCodes($copy))->toBe(['ILLIMITE-ETUDIANT', 'ILLIMITE-ETUDIANT-3M', 'ILLIMITE-ETUDIANT-12M']);
});

it('modifie une offre vendue sans toucher à ses codes, puis l\'archive', function (): void {
    $offer = catalogUnlimited($this);
    $sold = $offer->durations()->firstOrFail();
    event(new EntitlementGranted(1, 1, $this->branchA, $sold->public_id, $sold->code));

    Livewire::actingAs($this->owner)->test('catalog.offer-wizard', ['offer' => $offer->public_id])
        ->assertSet('step', 2)
        ->assertSee('figé depuis la première vente')
        ->set('name', 'Illimité Plus')
        ->set('rows.0.prices.all', '16000')
        ->call('next')
        ->call('save', 'keep')
        ->assertRedirect(route('catalog.offers.show', $offer->public_id));

    $offer->refresh();
    expect($offer->code)->toBe('ILLIMITE')
        ->and($offer->name->in('fr'))->toBe('Illimité Plus')
        ->and($offer->name->in('en'))->toBe('Unlimited')
        ->and(OfferPrice::query()->withoutGlobalScope('branch')->where('offer_duration_id', $sold->id)->value('amount_minor'))->toBe(16000);

    Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $offer->public_id])
        ->call('archive')
        ->assertSee('« Illimité Plus » est archivée.');
    expect(Offer::onlyTrashed()->count())->toBe(1);

    Livewire::actingAs($this->owner)->test('catalog.offer-list')
        ->call('pick', 'archived')
        ->assertSee('Illimité Plus')
        ->call('restore', $offer->public_id)
        ->assertSee('Illimité Plus est de retour');
});

it('montre les offres par famille, avec les prix de la succursale choisie', function (): void {
    catalogUnlimited($this, prices: [1 => [$this->branchA => '15000', $this->branchB => '17000']]);
    offerOnSale('Carnet', OfferKind::Pass, [$this->branchA => '17000'], 2, DurationUnit::Month, 10);

    Livewire::actingAs($this->owner)->test('catalog.offer-list')
        ->assertSee(['Illimité', 'Carnet', 'ILLIMITE', 'soit '.catalogMoney(13500).' par mois', '−10 %', 'soit '.catalogMoney(1700).' la séance'])
        ->call('pick', 'pass')
        ->assertDontSee('Illimité')
        ->call('pick', 'all')
        ->set('search', 'illim')
        ->assertSee('Illimité')
        ->assertDontSee('CARNET-10')
        ->set('search', 'carnet-10')
        ->assertSee('Carnet')
        ->set('search', '')
        ->call('showBranch', $this->branchB)
        ->assertSee(catalogMoney(17000))
        ->assertSee('Pas en vente ici');
});

it('ne montre au gérant que les prix de sa succursale et ce qui se vend, sans rien modifier', function (): void {
    catalogUnlimited($this, prices: [1 => [$this->branchA => '15000', $this->branchB => '17000']]);
    app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Projet soirée'], OfferKind::Pass, [new DurationInput(2, DurationUnit::Month, 10)], status: OfferStatus::Draft));
    app(BranchContext::class)->set($this->branchA);

    Livewire::actingAs($this->manager)->test('catalog.offer-list')
        ->assertSet('branch', $this->branchA)
        ->assertSee(catalogMoney(15000))
        ->assertDontSee('Club Démo B')
        ->assertDontSee('Nouvelle offre')
        ->assertDontSee('Projet soirée')
        ->assertDontSee('Brouillons')
        ->call('pick', 'draft')
        ->assertDontSee('Projet soirée')
        ->call('showBranch', $this->branchB)
        ->assertSet('branch', $this->branchA)
        ->call('publish', 'x')
        ->assertForbidden();
});
