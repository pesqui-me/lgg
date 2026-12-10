<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\ArchiveOffer;
use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\RestoreOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Actions\UpdateOffer;
use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Events\OfferPriceChanged;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Livewire\OfferForm;
use App\Modules\Catalog\Livewire\OfferList;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use App\Support\Branches\OutsideCurrentBranch;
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

function monthly(string $code = 'mensuel'): OfferInput
{
    return new OfferInput($code, ['fr' => 'Mensuel', 'en' => 'Monthly'], OfferKind::Membership, 1, DurationUnit::Month);
}

it('crée une offre avec un code normalisé et un nom par langue', function (): void {
    $offer = app(CreateOffer::class)->handle(monthly());

    expect($offer->code)->toBe('MENSUEL')
        ->and($offer->refresh()->name->in('en'))->toBe('Monthly')
        ->and($offer->name->in('de'))->toBe('Mensuel')
        ->and($offer->public_id)->toHaveLength(26);
});

it('refuse un code déjà pris, même par une offre archivée', function (): void {
    $offer = app(CreateOffer::class)->handle(monthly());
    app(ArchiveOffer::class)->handle($offer);

    app(CreateOffer::class)->handle(monthly('MENSUEL'));
})->throws(InvalidOffer::class);

it('exige une durée pour un abonnement et des séances pour un carnet', function (OfferInput $input, string $field): void {
    try {
        app(CreateOffer::class)->handle($input);
        $this->fail('Offre acceptée à tort');
    } catch (InvalidOffer $e) {
        expect($e->field)->toBe($field);
    }
})->with([
    'abonnement sans durée' => [new OfferInput('A1', ['fr' => 'A'], OfferKind::Membership), 'durationValue'],
    'carnet sans séances' => [new OfferInput('C1', ['fr' => 'C'], OfferKind::Pass, 2, DurationUnit::Month), 'sessions'],
    'sans nom' => [new OfferInput('S1', ['fr' => '  '], OfferKind::Single), 'name'],
    'code invalide' => [new OfferInput('a b', ['fr' => 'X'], OfferKind::Single), 'code'],
]);

it('ne garde pas de durée pour une séance unique', function (): void {
    $offer = app(CreateOffer::class)->handle(new OfferInput('SEANCE', ['fr' => 'Séance'], OfferKind::Single, 3, DurationUnit::Month, 5));

    expect($offer->duration_value)->toBeNull()->and($offer->sessions)->toBeNull();
});

it('modifie une offre', function (): void {
    $offer = app(CreateOffer::class)->handle(monthly());
    app(UpdateOffer::class)->handle($offer, new OfferInput('CARNET10', ['fr' => 'Carnet 10'], OfferKind::Pass, 2, DurationUnit::Month, 10, isPublic: false));

    $offer->refresh();
    expect($offer->code)->toBe('CARNET10')->and($offer->sessions)->toBe(10)->and($offer->is_public)->toBeFalse();
});

it('fixe un prix par succursale dans la devise de l\'organisation et prévient la direction', function (): void {
    Event::fake([OfferPriceChanged::class]);
    $offer = app(CreateOffer::class)->handle(monthly());

    $price = app(SetOfferPrice::class)->handle($offer, $this->branchA, '15 000');
    expect($price?->price->amountMinor)->toBe(15000)->and($price?->price->currency->code)->toBe('XOF');

    app(SetOfferPrice::class)->handle($offer, $this->branchA, '15000');
    app(SetOfferPrice::class)->handle($offer, $this->branchA, '18000');
    Event::assertDispatchedTimes(OfferPriceChanged::class, 2);

    expect(fn () => app(SetOfferPrice::class)->handle($offer, $this->branchA, 'beaucoup'))->toThrow(InvalidOffer::class);

    app(SetOfferPrice::class)->handle($offer, $this->branchA, '');
    expect(OfferPrice::query()->count())->toBe(0);
});

it('interdit d\'écrire le prix d\'une autre succursale que la succursale courante', function (): void {
    $offer = app(CreateOffer::class)->handle(monthly());
    app(BranchContext::class)->set($this->branchA);

    app(SetOfferPrice::class)->handle($offer, $this->branchB, '20000');
})->throws(OutsideCurrentBranch::class);

it('liste les offres publiques en vente dans une succursale', function (): void {
    $monthly = app(CreateOffer::class)->handle(monthly());
    $hidden = app(CreateOffer::class)->handle(new OfferInput('PRIVE', ['fr' => 'Privé'], OfferKind::Single, isPublic: false));
    $paused = app(CreateOffer::class)->handle(new OfferInput('PAUSE', ['fr' => 'Pause'], OfferKind::Single));
    $archived = app(CreateOffer::class)->handle(new OfferInput('VIEUX', ['fr' => 'Vieux'], OfferKind::Single));

    app(SetOfferPrice::class)->handle($monthly, $this->branchA, '15000');
    app(SetOfferPrice::class)->handle($monthly, $this->branchB, '12000');
    app(SetOfferPrice::class)->handle($hidden, $this->branchA, '1000');
    app(SetOfferPrice::class)->handle($paused, $this->branchA, '1000', available: false);
    app(SetOfferPrice::class)->handle($archived, $this->branchA, '1000');
    app(ArchiveOffer::class)->handle($archived);

    // Même depuis une autre succursale courante, le contrat lit la succursale demandée.
    app(BranchContext::class)->set($this->branchB);
    $offers = app(Offers::class)->publicForBranch($this->branchA, 'en');

    expect($offers)->toHaveCount(1)
        ->and($offers[0]->code)->toBe('MENSUEL')
        ->and($offers[0]->name)->toBe('Monthly')
        ->and($offers[0]->price->amountMinor)->toBe(15000)
        ->and(app(Offers::class)->find($monthly->public_id, $this->branchB)?->price->amountMinor)->toBe(12000)
        ->and(app(Offers::class)->find($paused->public_id, $this->branchA))->toBeNull();
});

it('archive puis remet en vente une offre', function (): void {
    $offer = app(CreateOffer::class)->handle(monthly());
    app(ArchiveOffer::class)->handle($offer);
    expect(Offer::query()->count())->toBe(0);

    app(RestoreOffer::class)->handle(Offer::onlyTrashed()->firstOrFail());
    expect(Offer::query()->count())->toBe(1);
});

it('ouvre le catalogue à la direction et aux gérants, pas à la caisse', function (): void {
    $this->actingAs($this->owner)->get(route('catalog.offers'))->assertOk();
    $this->actingAs($this->manager)->get(route('catalog.offers'))->assertOk();
    $this->actingAs($this->cashier)->get(route('catalog.offers'))->assertForbidden();
    $this->actingAs($this->manager)->get(route('catalog.offers.create'))->assertForbidden();
});

it('crée une offre depuis l\'écran et fixe ses prix', function (): void {
    Livewire::actingAs($this->owner)->test(OfferForm::class)
        ->set('code', 'trim')
        ->set('name.fr', 'Trimestre')
        ->set('kind', 'membership')
        ->set('durationValue', '3')
        ->set('durationUnit', 'month')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $offer = Offer::query()->where('code', 'TRIM')->firstOrFail();

    Livewire::actingAs($this->owner)->test(OfferForm::class, ['offer' => $offer->public_id])
        ->assertSet('prices.'.$this->branchA.'.amount', '')
        ->set('prices.'.$this->branchA.'.amount', '40000')
        ->call('savePrice', $this->branchA)
        ->assertHasNoErrors()
        ->set('prices.'.$this->branchB.'.amount', '35,5')
        ->call('savePrice', $this->branchB)
        ->assertHasErrors('prices.'.$this->branchB.'.amount');

    expect(OfferPrice::query()->where('branch_id', $this->branchA)->value('amount_minor'))->toBe(40000);
});

it('laisse un gérant fixer le prix de sa succursale seulement', function (): void {
    $offer = app(CreateOffer::class)->handle(monthly());
    app(BranchContext::class)->set($this->branchA);

    Livewire::actingAs($this->manager)->test(OfferForm::class, ['offer' => $offer->public_id])
        ->assertSee('Club Démo A')
        ->assertDontSee('Club Démo B')
        ->set('prices.'.$this->branchA.'.amount', '16000')
        ->call('savePrice', $this->branchA)
        ->assertHasNoErrors();

    expect(OfferPrice::query()->value('amount_minor'))->toBe(16000);

    Livewire::actingAs($this->manager)->test(OfferForm::class, ['offer' => $offer->public_id])
        ->call('savePrice', $this->branchB)->assertForbidden();
    Livewire::actingAs($this->manager)->test(OfferForm::class, ['offer' => $offer->public_id])
        ->set('code', 'PIRATE')->call('save')->assertForbidden();
    expect($offer->refresh()->code)->toBe('MENSUEL');
});

it('montre le prix de la succursale courante dans la liste', function (): void {
    $offer = app(CreateOffer::class)->handle(monthly());
    app(SetOfferPrice::class)->handle($offer, $this->branchA, '15000');
    app(BranchContext::class)->set($this->branchA);

    Livewire::actingAs($this->owner)->test(OfferList::class)
        ->assertSee('Mensuel')
        ->assertSee('15')
        ->call('archive', $offer->public_id)
        ->assertDontSee('Mensuel')
        ->set('showArchived', true)
        ->assertSee('Mensuel');
});
