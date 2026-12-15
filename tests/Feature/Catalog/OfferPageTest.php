<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->branchB = app(CreateBranch::class)->handle(new NewBranch('B', 'Club Démo B', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branchA));
    $this->cashier = app(InviteStaff::class)->handle(new NewStaff('Caisse Démo', 'caisse@example.test', Role::Cashier, $this->branchA));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** « Illimité » : 1 mois à 15 000 F dans A et B, 3 mois à 40 500 F dans A. */
function pageOffer(object $test, OfferStatus $status = OfferStatus::OnSale): Offer
{
    return app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Illimité'], OfferKind::Membership, [
        new DurationInput(1, DurationUnit::Month, prices: [$test->branchA => '15000', $test->branchB => '15000']),
        new DurationInput(3, DurationUnit::Month, prices: [$test->branchA => '40500']),
    ], status: $status), $test->owner->id);
}

it('montre la fiche de l\'offre : prix par succursale, règles et historique', function (): void {
    $offer = pageOffer($this);

    Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $offer->public_id])
        ->assertSee('Illimité')
        ->assertSee('ILLIMITE-3M')
        ->assertSee('Se fige à la première vente')
        ->assertSee('Club Démo B')
        ->assertSee('Pas vendue ici')
        ->assertSee('Clients actifs')
        ->assertSee('Changer le prix')
        ->call('showTab', 'regles')
        ->assertSet('tab', 'regles')
        ->assertSee('Autorisée')
        ->assertSee('La succursale d\'achat')
        ->call('showTab', 'historique')
        ->assertSee('Offre créée et mise en vente')
        ->assertSee('Propriétaire Démo')
        ->call('showTab', 'inconnu')
        ->assertSet('tab', 'prix');
});

it('ouvre la fiche à la direction, en lecture au gérant, et la ferme à la caisse', function (): void {
    $offer = pageOffer($this);
    $draft = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Projet soirée'], OfferKind::Single, [new DurationInput(prices: [$this->branchA => '2000'])], status: OfferStatus::Draft));

    $this->actingAs($this->owner)->get(route('catalog.offers.show', $offer->public_id))->assertOk()->assertSee('Changer le prix');
    $this->actingAs($this->owner)->get(route('catalog.offers.show', $draft->public_id))->assertOk()->assertSee('Mettre en vente');
    app(BranchContext::class)->set($this->branchA);
    $this->actingAs($this->manager)->get(route('catalog.offers.show', $offer->public_id))->assertOk()->assertSee(Money::of(15000, 'XOF')->format('fr'))->assertDontSee('Changer le prix')->assertDontSee('Club Démo B');
    $this->actingAs($this->manager)->get(route('catalog.offers.show', $draft->public_id))->assertNotFound();
    $this->actingAs($this->cashier)->get(route('catalog.offers.show', $offer->public_id))->assertForbidden();

    Livewire::actingAs($this->manager)->test('catalog.offer-page', ['offer' => $offer->public_id])
        ->call('openChange')
        ->assertForbidden();
});

it('programme un nouveau prix depuis le tiroir, en recalculant les autres durées', function (): void {
    $offer = pageOffer($this);
    $one = $offer->durations()->where('duration_value', 1)->firstOrFail();
    $three = $offer->durations()->where('duration_value', 3)->firstOrFail();

    Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $offer->public_id])
        ->call('openChange')
        ->assertSet('drawer', true)
        ->assertSet('changeBranches', [$this->branchA, $this->branchB])
        ->assertSet('from', '2027-01-01')
        ->assertSet('changePrices.'.$one->public_id, '15000')
        ->assertSee('Personne n\'a encore cette offre')
        ->assertSee('dans 22 jours')
        ->set('changePrices.'.$one->public_id, '18000')
        ->call('recalc')
        ->assertSet('changePrices.'.$three->public_id, '48600')
        ->assertSee('Programmer pour le 1 janvier 2027')
        ->call('applyChange')
        ->assertSet('drawer', false)
        ->assertSee('Nouveau prix programmé pour le 1 janvier 2027.')
        ->assertSee('Nouveau prix le 1 janvier 2027')
        ->call('cancelSchedule')
        ->assertSee('Changement annulé');

    expect(OfferPrice::query()->withoutGlobalScope('branch')->whereNotNull('next_from')->count())->toBe(0);
});

it('applique un prix tout de suite dans une seule succursale', function (): void {
    $offer = pageOffer($this);
    $one = $offer->durations()->where('duration_value', 1)->firstOrFail();

    Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $offer->public_id])
        ->call('openChange')
        ->call('toggleChangeBranch', $this->branchA)
        ->assertSet('changeBranches', [$this->branchB])
        ->call('toggleChangeBranch', $this->branchB)
        ->assertSet('changeBranches', [$this->branchB])
        ->set('when', 'now')
        ->assertSee('Les prochaines ventes')
        ->set('changePrices.'.$one->public_id, '12000')
        ->call('applyChange')
        ->assertSee('Nouveaux prix appliqués.');

    $prices = OfferPrice::query()->withoutGlobalScope('branch')->where('offer_duration_id', $one->id)->pluck('amount_minor', 'branch_id')->map(fn (mixed $v): int => (int) $v)->all();
    expect($prices)->toBe([$this->branchA => 15000, $this->branchB => 12000]);
});

it('garde le tiroir ouvert et explique un changement refusé', function (): void {
    $offer = pageOffer($this);

    Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $offer->public_id])
        ->call('openChange')
        ->call('applyChange')
        ->assertSet('drawer', true)
        ->assertSee('Aucun prix ne change');
});

it('met en vente, archive et remet en vente depuis la fiche', function (): void {
    $offer = pageOffer($this, OfferStatus::Draft);

    Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $offer->public_id])
        ->assertSee('Brouillon')
        ->call('publish')
        ->assertSee('Illimité est en vente.')
        ->call('archive')
        ->assertSee('« Illimité » est archivée.')
        ->assertSee('Offre archivée')
        ->call('restore')
        ->assertSee('Illimité est de retour');

    expect(Offer::query()->findOrFail($offer->id)->status)->toBe(OfferStatus::OnSale);
});

it('mène la liste vers la fiche et annonce le prix à venir', function (): void {
    $offer = pageOffer($this);
    $one = $offer->durations()->where('duration_value', 1)->firstOrFail();
    Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $offer->public_id])
        ->call('openChange')
        ->set('changePrices.'.$one->public_id, '18000')
        ->call('applyChange');

    app(BranchContext::class)->set($this->branchA);
    Livewire::actingAs($this->owner)->test('catalog.offer-list')
        ->assertSee(route('catalog.offers.show', $offer->public_id))
        ->assertSee('Dès le 1 janv.')
        ->assertSee('Clients actifs : 0');
});

it('duplique une offre et ouvre l\'assistant sur ses règles', function (): void {
    $offer = pageOffer($this);

    $this->actingAs($this->owner)->get(route('catalog.offers.create', ['depuis' => $offer->public_id]))->assertOk();
    Livewire::withQueryParams(['depuis' => $offer->public_id])->actingAs($this->owner)->test('catalog.offer-wizard')
        ->assertSet('step', 2)
        ->assertSet('kind', 'membership')
        ->assertSet('name', '');
    Livewire::withQueryParams(['etape' => '3'])->actingAs($this->owner)->test('catalog.offer-wizard', ['offer' => $offer->public_id])
        ->assertSet('step', 3)
        ->assertSee('Retour à l\'offre');
});

it('montre le prix moyen payé d\'une séance plutôt que des clients actifs', function (): void {
    $single = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Séance'], OfferKind::Single, [new DurationInput(prices: [$this->branchA => '2000'])]));

    Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $single->public_id])
        ->assertSee('Prix moyen payé')
        ->assertDontSee('Clients actifs')
        ->assertDontSee('Renouvellement');
});
