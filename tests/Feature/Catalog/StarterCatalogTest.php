<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateStarterCatalog;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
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
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('crée le catalogue de départ en brouillon, sans prix', function (): void {
    $offers = app(CreateStarterCatalog::class)->handle(['trial', 'membership', 'inconnu', 'pass', 'single'], $this->owner->id);

    // Dans l'ordre des modèles, pas dans celui de la demande.
    expect(array_map(fn (Offer $o): string => $o->code, $offers))->toBe(['TOUT-ACCES', 'CARNET', 'SEANCE', 'DECOUVERTE'])
        ->and(collect($offers)->every(fn (Offer $o): bool => $o->status === OfferStatus::Draft))->toBeTrue()
        ->and(OfferPrice::query()->withoutGlobalScope('branch')->count())->toBe(0);

    [$membership, $pass, $single, $trial] = array_map(fn (Offer $o): Offer => $o->fresh(['durations']), $offers);
    expect($membership->name->in('fr'))->toBe('Tout accès')
        ->and($membership->kind)->toBe(OfferKind::Membership)
        ->and($membership->durations->pluck('duration_value')->all())->toBe([1, 3, 6, 12])
        ->and($membership->allow_pause)->toBeTrue()
        ->and($membership->is_public)->toBeTrue()
        ->and($pass->durations->pluck('sessions')->all())->toBe([5, 10, 20])
        ->and($pass->durations->first()->duration_unit)->toBe(DurationUnit::Month)
        ->and($single->is_public)->toBeFalse()
        ->and($trial->kind)->toBe(OfferKind::Trial)
        ->and($trial->durations->first()->duration_unit)->toBe(DurationUnit::Week);
});

it('ne crée le catalogue de départ qu\'une fois, et pas vide', function (): void {
    expect(fn () => app(CreateStarterCatalog::class)->handle([]))->toThrow(InvalidOffer::class, 'Choisissez au moins une offre.');

    app(CreateStarterCatalog::class)->handle(['single']);
    expect(fn () => app(CreateStarterCatalog::class)->handle(['membership']))->toThrow(InvalidOffer::class, 'Le catalogue a déjà des offres');
    expect(Offer::query()->count())->toBe(1);
});

it('propose le catalogue de départ à la direction quand il n\'y a aucune offre', function (): void {
    Livewire::actingAs($this->owner)->test('catalog.offer-list')
        ->assertSee('Votre catalogue est vide')
        ->assertSee('Coaching privé')
        ->assertSee('Créer ces 4 offres en brouillon')
        ->call('pickStarter', 'coaching')
        ->call('pickStarter', 'single')
        ->assertSee('Créer ces 4 offres en brouillon')
        ->call('pickStarter', 'pas-un-modele')
        ->call('createStarter')
        ->assertSet('filter', 'draft')
        ->assertSee('4 offres créées en brouillon. Mettez leurs prix, puis « Mettre en vente ».')
        ->assertSee('Coaching privé')
        ->assertSee('Prix à mettre')
        ->assertSee('Mettre les prix')
        ->assertDontSeeHtml('wire:click="publish(')
        ->assertDontSee('Votre catalogue est vide');

    expect(Offer::query()->pluck('code')->all())->toBe(['TOUT-ACCES', 'CARNET', 'DECOUVERTE', 'COACHING-PRIVE']);
});

it('laisse le gérant devant un catalogue vide, sans catalogue de départ', function (): void {
    app(BranchContext::class)->set($this->branchA);
    Livewire::actingAs($this->manager)->test('catalog.offer-list')
        ->assertSee('Votre catalogue est vide')
        ->assertDontSee('Coaching privé')
        ->call('createStarter')
        ->assertForbidden();
});

it('met une offre de départ en vente une fois ses prix saisis', function (): void {
    [$membership] = app(CreateStarterCatalog::class)->handle(['membership'], $this->owner->id);

    Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $membership->public_id])
        ->assertSee('Mettre les prix')
        ->assertDontSeeHtml('wire:click="publish"');

    Livewire::actingAs($this->owner)->test('catalog.offer-wizard', ['offer' => $membership->public_id])
        ->assertSet('branches', [$this->branchA, $this->branchB])
        ->set('rows.0.prices.all', '15000')
        ->set('rows.1.prices.all', '40500')
        ->set('rows.2.prices.all', '76500')
        ->set('rows.3.prices.all', '144000')
        ->call('next')
        ->call('save', 'sale')
        ->assertRedirect(route('catalog.offers.show', $membership->public_id));

    expect($membership->fresh()->status)->toBe(OfferStatus::OnSale)
        ->and(OfferPrice::query()->withoutGlobalScope('branch')->where('offer_id', $membership->id)->count())->toBe(8);
});
