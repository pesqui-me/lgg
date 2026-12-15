<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\ArchiveOffer;
use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\ReorderOffers;
use App\Modules\Catalog\Actions\UpdateOfferShowcase;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferEvent;
use App\Modules\Catalog\Queries\OfferDirectory;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Site\Livewire\Purchase;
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
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->branchB = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branchA));
    $this->cashier = app(InviteStaff::class)->handle(new NewStaff('Caisse Démo', 'caisse@example.test', Role::Cashier, $this->branchA));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** « Illimité » : 1 mois à 15 000 F (Calavi et Fidjrossè), 3 mois à 40 500 F et 12 mois à 150 000 F (Calavi). */
function showcaseOffer(object $test, bool $public = true, OfferStatus $status = OfferStatus::OnSale, ?array $highlights = null): Offer
{
    return app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Illimité'], OfferKind::Membership, [
        new DurationInput(1, DurationUnit::Month, prices: [$test->branchA => '15000', $test->branchB => '15000']),
        new DurationInput(3, DurationUnit::Month, prices: [$test->branchA => '40500']),
        new DurationInput(12, DurationUnit::Month, prices: [$test->branchA => '150000']),
    ], description: ['fr' => 'Toutes les machines, tous les cours.'], isPublic: $public, status: $status, highlights: $highlights), $test->owner->id);
}

it('enregistre la vitrine par langue et note les langues modifiées dans l\'historique', function (): void {
    $offer = showcaseOffer($this);

    $saved = app(UpdateOfferShowcase::class)->handle($offer, [
        'fr' => '  Toutes les machines, tous les cours.  ',
        'en' => 'Every machine, every class.',
        'xx' => 'Langue inconnue',
    ], [
        'fr' => [' Coach présent à chaque séance ', '', 'Douches et casiers'],
        'en' => ['A coach at every session'],
    ], $this->owner->id);

    expect($saved->fresh()->description->values)->toBe(['fr' => 'Toutes les machines, tous les cours.', 'en' => 'Every machine, every class.'])
        ->and($saved->fresh()->highlights->values)->toBe(['fr' => ['Coach présent à chaque séance', 'Douches et casiers'], 'en' => ['A coach at every session']])
        ->and($saved->fresh()->highlights->in('de'))->toBe(['Coach présent à chaque séance', 'Douches et casiers']);

    $event = OfferEvent::query()->where('offer_id', $offer->id)->where('kind', OfferEventKind::ShowcaseChanged)->sole();
    expect($event->data['locales'])->toBe(['fr', 'en']);

    // Rien de changé : pas de nouvelle ligne d'historique.
    app(UpdateOfferShowcase::class)->handle($offer->fresh(), ['fr' => 'Toutes les machines, tous les cours.', 'en' => 'Every machine, every class.'], [
        'fr' => ['Coach présent à chaque séance', 'Douches et casiers'], 'en' => ['A coach at every session'],
    ]);
    expect(OfferEvent::query()->where('offer_id', $offer->id)->where('kind', OfferEventKind::ShowcaseChanged)->count())->toBe(1);

    Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $offer->public_id])
        ->call('showTab', 'historique')
        ->assertSee('Vitrine modifiée : Français, Anglais.');
});

it('refuse une vitrine trop longue ou une offre archivée', function (array $pitch, array $highlights, string $field): void {
    $offer = showcaseOffer($this);

    expect(fn () => app(UpdateOfferShowcase::class)->handle($offer, $pitch, $highlights))
        ->toThrow(fn (InvalidOffer $e) => expect($e->field)->toBe($field));
})->with([
    'six points forts' => [['fr' => 'Accroche'], ['fr' => ['1', '2', '3', '4', '5', '6']], 'highlights'],
    'un point fort trop long' => [['fr' => 'Accroche'], ['fr' => [str_repeat('a', 61)]], 'highlights'],
    'une accroche trop longue' => [['fr' => str_repeat('a', 81)], [], 'description'],
]);

it('ne modifie plus la vitrine d\'une offre archivée', function (): void {
    $offer = showcaseOffer($this);
    app(ArchiveOffer::class)->handle($offer, $this->owner->id);

    expect(fn () => app(UpdateOfferShowcase::class)->handle($offer->fresh() ?? Offer::withTrashed()->findOrFail($offer->id), ['fr' => 'Autre'], []))
        ->toThrow(InvalidOffer::class, 'Cette offre est archivée');
});

it('range les offres dans l\'ordre donné, les autres ensuite', function (): void {
    $a = showcaseOffer($this);
    $b = offerOnSale('Carnet', OfferKind::Pass, [$this->branchA => '20000'], 3, DurationUnit::Month, 10)->offer;
    $c = offerOnSale('Séance', OfferKind::Single, [$this->branchA => '2500'])->offer;

    app(ReorderOffers::class)->handle([$c->public_id, 'inconnu', $a->public_id, $c->public_id]);

    expect([$c->fresh()->sort_order, $a->fresh()->sort_order, $b->fresh()->sort_order])->toBe([1, 2, 3])
        ->and(array_map(fn ($s) => $s->offerName, app(OfferDirectory::class)->publicForBranch($this->branchA, 'fr')))
        ->toBe(['Séance', 'Illimité', 'Illimité', 'Illimité', 'Carnet']);
});

it('change l\'ordre depuis la liste des offres (direction seulement)', function (): void {
    $a = showcaseOffer($this);
    $b = offerOnSale('Carnet', OfferKind::Pass, [$this->branchA => '20000'], 3, DurationUnit::Month, 10)->offer;

    Livewire::actingAs($this->owner)->test('catalog.offer-list')
        ->assertSee('Ordre sur le site')
        ->call('toggleOrdering')
        ->assertSee('Ordre sur le site et à la caisse')
        ->assertSee('Monter « Carnet »')
        ->call('reorder', [$b->public_id, $a->public_id])
        ->assertSee('Ordre enregistré.');

    expect($b->fresh()->sort_order)->toBe(1)->and($a->fresh()->sort_order)->toBe(2);

    app(BranchContext::class)->set($this->branchA);
    Livewire::actingAs($this->manager)->test('catalog.offer-list')
        ->assertDontSee('Ordre sur le site')
        ->call('toggleOrdering')
        ->assertForbidden();
});

it('modifie la vitrine dans l\'onglet : points forts par glisser, autres langues, lien d\'achat', function (): void {
    $offer = showcaseOffer($this, highlights: ['fr' => ['Coach présent', 'Douches']]);

    Livewire::actingAs($this->owner)->test('catalog.offer-showcase', ['offer' => $offer->public_id])
        ->assertSet('lines', ['Coach présent', 'Douches'])
        ->assertSee('Français · langue principale')
        ->assertSee('À traduire')
        ->assertSee('/clubs/cal/offres/'.$offer->public_id)
        ->assertSee(route('catalog.offers.poster', ['offer' => $offer->public_id, 'club' => 'cal']))
        ->assertSeeHtml('aria-checked="true" wire:click="pickClub('.$this->branchA.')"')
        ->call('addLine')
        ->set('lines.2', 'Ouvert 7 j sur 7')
        ->call('moveLine', 2, 0)
        ->assertSet('lines', ['Ouvert 7 j sur 7', 'Coach présent', 'Douches'])
        ->call('removeLine', 2)
        ->set('pitch.en', 'Every machine, every class.')
        ->set('translated.en', "Open 7 days a week\n\nA coach on site")
        ->call('save')
        ->assertSet('error', '')
        ->assertSee('Vitrine enregistrée.')
        ->assertSee('Traduit')
        ->call('pickClub', $this->branchB)
        ->assertSee('/clubs/fid/offres/'.$offer->public_id)
        ->assertSeeHtml('aria-checked="true" wire:click="pickClub('.$this->branchB.')"');

    expect($offer->fresh()->highlights->values)->toBe([
        'fr' => ['Ouvert 7 j sur 7', 'Coach présent'],
        'en' => ['Open 7 days a week', 'A coach on site'],
    ])->and($offer->fresh()->description->in('en'))->toBe('Every machine, every class.');
});

it('dit pourquoi une offre n\'a pas de lien d\'achat', function (): void {
    $counter = showcaseOffer($this, public: false);
    $draft = showcaseOffer($this, status: OfferStatus::Draft);

    Livewire::actingAs($this->owner)->test('catalog.offer-showcase', ['offer' => $counter->public_id])
        ->assertSee('Pas sur le site : elle se vend au comptoir.')
        ->assertDontSee('/clubs/cal/offres/');
    Livewire::actingAs($this->owner)->test('catalog.offer-showcase', ['offer' => $draft->public_id])
        ->assertSee('Brouillon : le lien et le code QR marcheront dès la mise en vente.');
});

it('laisse le gérant consulter la vitrine et le lien de sa succursale sans la modifier', function (): void {
    $offer = showcaseOffer($this);
    app(BranchContext::class)->set($this->branchA);

    Livewire::actingAs($this->manager)->test('catalog.offer-showcase', ['offer' => $offer->public_id])
        ->assertSee('Toutes les machines, tous les cours.')
        ->assertDontSeeHtml('id="f-pitch"')
        ->assertSee('/clubs/cal/offres/'.$offer->public_id)
        ->assertDontSee('Club Démo Fidjrossè')
        ->assertDontSee('Enregistrer la vitrine')
        ->call('save')
        ->assertForbidden();
});

it('imprime l\'affiche A4 d\'une offre vendue en ligne dans le club', function (): void {
    $offer = showcaseOffer($this, highlights: ['fr' => ['Coach présent à chaque séance']]);

    $this->actingAs($this->owner)->get(route('catalog.offers.poster', ['offer' => $offer->public_id, 'club' => 'cal']))
        ->assertOk()
        ->assertSee('Illimité')
        ->assertSee('Toutes les machines, tous les cours.')
        ->assertSee('Coach présent à chaque séance')
        ->assertSee('dès')
        // 150 000 F sur 12 mois : 12 500 F par mois, comme sur le site.
        ->assertSee(Money::of(12500, 'XOF')->format('fr'))
        ->assertSee('par mois')
        ->assertSee('12 mois')
        ->assertSee('Scannez pour acheter en ligne')
        ->assertSee('/clubs/cal/offres/'.$offer->public_id);

    $counter = showcaseOffer($this, public: false);
    $this->actingAs($this->owner)->get(route('catalog.offers.poster', ['offer' => $counter->public_id, 'club' => 'cal']))->assertNotFound();
    $this->actingAs($this->owner)->get(route('catalog.offers.poster', ['offer' => $offer->public_id, 'club' => 'zzz']))->assertNotFound();

    app(BranchContext::class)->set($this->branchA);
    $this->actingAs($this->manager)->get(route('catalog.offers.poster', ['offer' => $offer->public_id, 'club' => 'cal']))->assertOk();
    $this->actingAs($this->manager)->get(route('catalog.offers.poster', ['offer' => $offer->public_id, 'club' => 'fid']))->assertNotFound();
    $this->actingAs($this->cashier)->get(route('catalog.offers.poster', ['offer' => $offer->public_id, 'club' => 'cal']))->assertForbidden();
});

it('écrit les points forts dans l\'assistant sans effacer les autres langues', function (): void {
    $offer = showcaseOffer($this, highlights: ['fr' => ['Coach présent'], 'en' => ['A coach on site']]);

    Livewire::actingAs($this->owner)->test('catalog.offer-wizard', ['offer' => $offer->public_id])
        ->assertSet('highlights', ['Coach présent', '', ''])
        ->set('highlights.1', 'Douches et casiers')
        ->call('save', 'keep')
        ->assertRedirect(route('catalog.offers.show', $offer->public_id));

    expect($offer->fresh()->highlights->values)->toBe(['fr' => ['Coach présent', 'Douches et casiers'], 'en' => ['A coach on site']]);
});

it('montre les points forts en premier sur la page d\'achat du site', function (): void {
    $offer = showcaseOffer($this, highlights: ['fr' => ['Coach présent à chaque séance'], 'en' => ['A coach at every session']]);

    app()->setLocale('fr');
    Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $offer->public_id])
        ->assertViewHas('highlights', fn (array $lines): bool => $lines[0] === 'Coach présent à chaque séance');
});
