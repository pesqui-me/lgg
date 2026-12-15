<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Models\Sale;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $offer = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Illimité'], OfferKind::Membership, [
        new DurationInput(1, DurationUnit::Month, prices: [$this->branch->id => '15000']),
        new DurationInput(3, DurationUnit::Month, prices: [$this->branch->id => '42000']),
    ]));
    $this->month = $offer->durations()->where('duration_value', 1)->firstOrFail();
    $this->quarter = $offer->durations()->where('duration_value', 3)->firstOrFail();
    $this->trial = offerOnSale('Découverte', OfferKind::Trial, [$this->branch->id => '0'], 7, DurationUnit::Day);
    $this->pass = offerOnSale('Carnet', OfferKind::Pass, [$this->branch->id => '20000'], 3, DurationUnit::Month, 10);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01'));
    $this->desk = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Manager, $this->branch->id));
    openDrawer($this->desk->id, $this->branch->id);
    app(BranchContext::class)->set($this->branch->id);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function deskMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

function deskSell(object $test, OfferDuration $duration, string $startsOn = '2026-12-10'): Sale
{
    $amount = (int) $duration->prices()->value('amount_minor');

    return app(RecordSale::class)->handle(new NewSale(
        $test->person->id,
        $test->branch->id,
        [new SaleLineInput($duration->public_id, CarbonImmutable::parse($startsOn))],
        $amount > 0 ? [new PaymentInput(PaymentMethod::Cash, $amount)] : [],
    ));
}

it('montre une tuile par offre, au plus bas prix, puis ses durées avec l\'équivalent par mois', function (): void {
    Livewire::actingAs($this->desk)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        // Ticket vide : ni remise ni encaissement avant la première offre.
        ->assertSee('Choisissez une offre')
        ->assertDontSee('Encaisser')
        ->assertDontSee('Remise accueil');

    $desk = Livewire::actingAs($this->desk)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->assertSee('Illimité')
        ->assertSee('dès')
        ->assertSee(deskMoney(15000))
        ->assertDontSee('Quelle durée pour Illimité ?');

    $desk->call('pickOffer', $this->month->offer->public_id)
        ->assertSet('picked', $this->month->offer->public_id)
        // Plusieurs durées : on choisit avant de remplir la ligne.
        ->assertSet('lines.0.offer', '')
        ->assertSee('Quelle durée pour Illimité ?')
        ->assertSee(deskMoney(14000).' / mois')
        ->assertSee('Choisissez la durée')
        ->call('pickDuration', $this->quarter->public_id)
        ->assertSet('lines.0.offer', $this->quarter->public_id)
        ->assertSee('Du 10 déc. au 9 mars 2027')
        ->assertSee('Encaisser '.deskMoney(42000));

    // Une offre à durée unique va directement au ticket.
    $desk->call('addLine')
        ->assertSet('active', 1)
        ->call('pickOffer', $this->pass->offer->public_id)
        ->assertSet('lines.1.offer', $this->pass->public_id)
        ->assertSee('Du 10 déc. au 9 mars 2027 · 10 séances')
        ->assertSee('Encaisser '.deskMoney(62000));
});

it('ouvre la découverte une fois, aux nouveaux clients seulement', function (): void {
    Livewire::actingAs($this->desk)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->assertSee('Nouveau client')
        ->assertSee('Une fois par personne')
        ->call('pickOffer', $this->trial->offer->public_id)
        ->assertSet('lines.0.offer', $this->trial->public_id);

    deskSell($this, $this->trial);
    Livewire::actingAs($this->desk)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->assertSee('Déjà faite le 10 déc.')
        ->call('pickOffer', $this->trial->offer->public_id)
        ->assertSet('lines.0.offer', '')
        // Ni par le scan.
        ->set('offerSearch', $this->trial->code)
        ->call('scan')
        ->assertSet('lines.0.offer', '')
        ->assertSee('Découverte : Déjà faite le 10 déc.');

    $other = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 02'));
    $this->person = $other;
    deskSell($this, $this->month);
    Livewire::actingAs($this->desk)->test(SaleDesk::class, ['clientRef' => $other->code])
        ->assertDontSee('Nouveau client')
        ->assertSee('Nouveaux clients seulement')
        ->call('pickOffer', $this->trial->offer->public_id)
        ->assertSet('lines.0.offer', '');
});

it('commence à la suite par défaut, et montre ce que coûtent « Aujourd\'hui » et une autre date', function (): void {
    deskSell($this, $this->month);
    // Préventes jusqu'à 45 jours : de quoi choisir une date après la fin, avec un trou.
    app(UpdateSetting::class)->handle('entitlements.presale_max_days', 45, SettingScope::Branch, $this->branch->id);

    $desk = Livewire::actingAs($this->desk)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->assertSee('Déjà payé jusqu\'au 9 janv. (Illimité · 1 mois)')
        ->call('pickOffer', $this->month->offer->public_id)
        ->call('pickDuration', $this->month->public_id)
        // Par défaut, le nouveau mois s'enchaîne : aucun jour perdu.
        ->assertSee('À la suite · dim. 10 janv.')
        ->assertSee('Du 10 janv. au 9 févr. 2027')
        ->assertSee('Aucun jour perdu')
        ->assertSee('31 jours déjà payés seraient perdus')
        // « Aujourd'hui » reste possible, mais l'écran dit ce qui se perd.
        ->call('startToday', 0)
        ->assertSet('lines.0.startsOn', '2026-12-10')
        ->assertSet('lines.0.follow', false)
        ->assertSee('Awa Démo perd 31 jours déjà payés')
        ->assertSee('Commencer à la suite, le dim. 10 janv.')
        ->assertSee('31 jours perdus')
        // Une autre date après la fin laisse un trou : il se voit aussi.
        ->set('lines.0.startsOn', '2027-01-15')
        ->assertSet('lines.0.follow', false)
        ->assertSee('Le ven. 15 janv.')
        ->assertSee('5 jours sans abonnement pour Awa Démo')
        ->assertSee('Du dim. 10 janv. au jeu. 14 janv., l\'entrée sera refusée.')
        ->call('startAfter', 0)
        ->call('save')
        ->assertSet('error', '');

    $sale = Sale::query()->latest('id')->firstOrFail();
    $right = Entitlement::query()->findOrFail($sale->lines()->value('entitlement_id'));
    expect($right->starts_on->toDateString())->toBe('2027-01-10');
    $desk->assertSee('Encaissé');
});

it('enchaîne deux abonnements du même ticket, et vend sans « à la suite » à un client sans abonnement', function (): void {
    $desk = Livewire::actingAs($this->desk)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->call('pickOffer', $this->month->offer->public_id)
        ->call('pickDuration', $this->month->public_id)
        ->assertDontSee('À la suite ·')
        ->assertSee('Accès dès aujourd\'hui.')
        ->call('addLine')
        ->call('pickOffer', $this->month->offer->public_id)
        ->call('pickDuration', $this->quarter->public_id)
        // Le trimestre suit le mois vendu dans le même ticket.
        ->assertSee('À la suite · dim. 10 janv.')
        ->assertSee('Du 10 janv. au 9 avr. 2027')
        ->call('save')
        ->assertSet('error', '');

    $rights = Entitlement::query()->orderBy('starts_on')->get();
    expect($rights->map(fn (Entitlement $e): string => $e->starts_on->toDateString().'→'.$e->base_ends_on?->toDateString())->all())
        ->toBe(['2026-12-10→2027-01-09', '2027-01-10→2027-04-09']);
    $desk->assertSee('Encaissé');
});

it('refuse un début avant aujourd\'hui et une prévente trop lointaine', function (): void {
    Livewire::actingAs($this->desk)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->call('pickOffer', $this->month->offer->public_id)
        ->call('pickDuration', $this->month->public_id)
        ->assertSee('Prévente possible jusqu\'au sam. 9 janv., active seule le jour venu.')
        ->set('lines.0.startsOn', '2026-12-09')
        ->assertSee('Le début ne peut pas être avant aujourd\'hui.')
        ->call('save')
        ->assertSet('error', 'Le début ne peut pas être avant aujourd\'hui.')
        ->set('lines.0.startsOn', '2027-01-10')
        ->assertSee('Trop loin : une prévente commence au plus tard le sam. 9 janv., sinon à la suite.')
        ->call('save')
        ->assertSet('error', 'Trop loin : une prévente commence au plus tard le 9 janvier 2027 (30 jours), ou à la suite de ce qui est déjà payé.')
        ->set('lines.0.startsOn', '2027-01-09')
        ->assertSee('Prévente : l\'abonnement commence le sam. 9 janv. et s\'active seul ce jour-là.')
        ->call('save')
        ->assertSet('error', '');

    expect(Entitlement::query()->value('starts_on')?->toDateString())->toBe('2027-01-09');
});

it('calcule la remise accueil en pour cent et refuse au-delà du plafond', function (): void {
    Livewire::actingAs($this->desk)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->call('pickOffer', $this->month->offer->public_id)
        ->call('pickDuration', $this->month->public_id)
        ->set('discountPercent', '10')
        ->assertSee("Remise (10\u{202F}%)")
        ->assertSee('−'.deskMoney(1500))
        ->assertSee('Encaisser '.deskMoney(13500))
        ->set('discountPercent', '25')
        ->assertSee("Au plus 20\u{202F}% à la caisse. Pour plus, faites une offre ou une promotion dans Offres.")
        ->set('discountPercent', '10')
        ->set('discountReason', 'Fidèle depuis 2019')
        ->call('save')
        ->assertSet('error', '');

    $sale = Sale::query()->firstOrFail();
    expect($sale->discount_minor)->toBe(1500)->and($sale->total()->amountMinor)->toBe(13500);
});

it('va au ticket avec un code d\'offre scanné et le dit quand il est inconnu', function (): void {
    Livewire::actingAs($this->desk)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->set('offerSearch', mb_strtolower($this->quarter->code))
        ->call('scan')
        ->assertSet('lines.0.offer', $this->quarter->public_id)
        ->assertSet('offerSearch', '')
        ->set('offerSearch', 'INCONNU-9')
        ->call('scan')
        ->assertSee('Aucune offre en vente ici avec le code INCONNU-9.')
        ->set('offerSearch', 'carn')
        ->assertSee('Carnet')
        ->assertDontSee('Découverte');
});

it('passe le ticket en « Encaissé » puis repart de zéro', function (): void {
    Livewire::actingAs($this->desk)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->call('pickOffer', $this->pass->offer->public_id)
        ->call('pickMethod', 'mobile_money')
        ->call('save')
        ->assertSee('Encaissé : '.deskMoney(20000))
        ->assertSee('Vente CAL-000001 enregistrée.')
        ->assertSee('Nouvelle vente')
        ->assertSee('Carnet · 10 séances')
        // Encaissé : on ne choisit plus d'offre ni de client sur ce ticket.
        ->assertDontSee('Chercher, ou scanner un code d')
        ->assertDontSee('Changer de client')
        // Un second clic ne vend pas deux fois.
        ->call('save')
        ->call('newSale')
        ->assertSet('sold', '')
        ->assertSet('personId', null)
        ->assertSet('lines', [['offer' => '', 'startsOn' => '2026-12-10', 'follow' => true, 'change' => false]]);

    expect(Sale::query()->count())->toBe(1)
        ->and(Sale::query()->firstOrFail()->payments()->value('method'))->toBe(PaymentMethod::MobileMoney);
});

it('dit d\'un client s\'il est nouveau, sa découverte et jusqu\'où il est couvert', function (): void {
    $holders = app(OfferHolders::class);
    expect($holders->standing($this->person->id, '2026-12-10'))
        ->isNew->toBeTrue()->trialOn->toBeNull()->coveredUntil->toBeNull();

    deskSell($this, $this->trial);
    deskSell($this, $this->month);
    deskSell($this, $this->month, '2027-01-10');
    $standing = $holders->standing($this->person->id, '2026-12-10');
    expect($standing->isNew)->toBeFalse()
        ->and($standing->trialOn)->toBe('2026-12-10')
        ->and($standing->coveredUntil)->toBe('2027-02-09');

    // Un abonnement fini ne se prolonge pas « à la suite ».
    expect($holders->standing($this->person->id, '2027-03-01')->coveredUntil)->toBeNull();
});

it('donne le dernier jour d\'un droit avant de le vendre', function (): void {
    $rights = app(Entitlements::class);
    $start = CarbonImmutable::parse('2026-12-10');
    expect($rights->lastDay($start, OfferKind::Membership, 1, DurationUnit::Month)?->toDateString())->toBe('2027-01-09')
        ->and($rights->lastDay($start, OfferKind::Pass, 3, DurationUnit::Month)?->toDateString())->toBe('2027-03-09')
        ->and($rights->lastDay($start, OfferKind::Pass, null, null))->toBeNull();
});
