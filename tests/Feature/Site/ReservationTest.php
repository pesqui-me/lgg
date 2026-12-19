<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Payments\Actions\UpdatePaymentProviders;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Site\Actions\AlertLapsedReservations;
use App\Modules\Site\Actions\CollectReservation;
use App\Modules\Site\Actions\PlaceOrder;
use App\Modules\Site\Actions\UpdateClubPage;
use App\Modules\Site\Data\OrderRequest;
use App\Modules\Site\Events\ReservationLapsed;
use App\Modules\Site\Events\ReservationPlaced;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Exceptions\SiteRefused;
use App\Modules\Site\Livewire\ClubPagesStudio;
use App\Modules\Site\Livewire\OrderList;
use App\Modules\Site\Livewire\Purchase;
use App\Modules\Site\Mail\OrderReceiptMail;
use App\Modules\Site\Models\SiteOrder;
use App\Modules\Site\Queries\SiteTodos;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2, 'modules' => ['online_payments']]);
    // Jeudi 10 décembre, 11 h à Calavi.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->month = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000'], 1, DurationUnit::Month);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function reserveOnSite(string $offer, string $phone = '+229 01 70 00 00 01', bool $choose = false): Testable
{
    return Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $offer])
        ->call('openSheet', $choose)
        ->set('name', 'Afi Démo')
        ->set('email', 'afi@example.test')
        ->set('phone', $phone)
        ->call('submit');
}

function reservationMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

it('fait réserver et payer à l\'accueil quand le paiement en ligne est coupé', function (): void {
    Event::fake([ReservationPlaced::class]);

    Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $this->month->public_id])
        ->assertSee('Réserver')
        ->assertSee('Réservez maintenant, payez à l\'accueil sous 48 h.')
        ->assertDontSee('Continuer vers le paiement')
        ->call('openSheet', true)
        ->assertSee('Réserver, payer à l\'accueil')
        ->assertSee(reservationMoney(15000).' à payer à l\'accueil de Club Démo Calavi sous 48 h.');

    reserveOnSite($this->month->public_id)->assertHasNoErrors()->assertRedirect();

    $order = SiteOrder::query()->sole();
    expect($order->isReservation())->toBeTrue()
        ->and($order->isPaid())->toBeFalse()
        ->and($order->payment_public_id)->toBeNull()
        ->and($order->reserved_at?->toDateTimeString())->toBe('2026-12-10 10:00:00');
    Event::assertDispatched(ReservationPlaced::class, fn (ReservationPlaced $e): bool => $e->code === $order->code && $e->until === 'samedi 12 décembre à 11 h');
    Mail::assertSent(OrderReceiptMail::class, function (OrderReceiptMail $mail) use ($order): bool {
        $mail->assertSeeInHtml('à payer à l\'accueil avant samedi 12 décembre à 11 h', false);

        return $mail->envelope()->subject === config('app.name').' — votre réservation '.$order->code
            || str_contains((string) $mail->envelope()->subject, 'votre réservation '.$order->code);
    });
});

it('laisse choisir de réserver même quand le paiement en ligne est ouvert', function (): void {
    config(['payments.fedapay' => ['sandbox' => true, 'secret_key' => 'sk_test_demo', 'webhook_secret' => 'wh']]);
    app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);

    Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $this->month->public_id])
        ->assertSee('Acheter')
        ->assertSee('Réserver et payer à l\'accueil')
        ->call('openSheet')
        ->assertSee('Continuer vers le paiement')
        ->assertSee('Réserver et payer à l\'accueil')
        ->call('openSheet', true)
        ->assertSet('reserve', true)
        ->assertSee('Payer en ligne maintenant');

    reserveOnSite($this->month->public_id, choose: true)->assertRedirect();

    $order = SiteOrder::query()->sole();
    expect($order->isReservation())->toBeTrue()->and($order->payment_public_id)->toBeNull();
});

it('montre la réservation, puis le délai dépassé, sur la page de commande', function (): void {
    [$order] = app(PlaceOrder::class)->handle(new OrderRequest('cal', $this->month->public_id, 'Afi Démo', 'afi@example.test', '+229 01 70 00 00 02', 'fr'), true);

    $this->get(route('site.order', $order).'?lang=fr')->assertOk()
        ->assertSee('Réservation enregistrée')
        ->assertSee($order->code)
        ->assertSee(reservationMoney(15000).' à payer à l\'accueil de Club Démo Calavi avant samedi 12 décembre à 11 h.')
        ->assertSee('À payer à l\'accueil');

    CarbonImmutable::setTestNow('2026-12-12 10:30:00');
    $this->get(route('site.order', $order).'?lang=fr')->assertOk()
        ->assertSee('Délai dépassé')
        ->assertSee('Le délai pour payer est passé.');
});

it('règle le délai de réservation club par club dans le Studio', function (): void {
    $admin = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Owner, null));

    Livewire::actingAs($admin)->test(ClubPagesStudio::class)
        ->assertSet('clubs.'.$this->branch->id.'.hours', 48)
        ->set('clubs.'.$this->branch->id.'.hours', 1)
        ->call('save', $this->branch->id)
        ->assertHasErrors('clubs.'.$this->branch->id.'.hours')
        ->set('clubs.'.$this->branch->id.'.hours', 24)
        ->call('save', $this->branch->id)
        ->assertHasNoErrors();

    [$order] = app(PlaceOrder::class)->handle(new OrderRequest('cal', $this->month->public_id, 'Afi Démo', 'afi@example.test', '+229 01 70 00 00 03', 'fr'), true);
    $this->get(route('site.order', $order).'?lang=fr')->assertSee('avant vendredi 11 décembre à 11 h');

    expect(fn () => app(UpdateClubPage::class)->handle($this->branch->id, [], '', false, null, 500))->toThrow(SiteRefused::class);
});

it('prévient le gérant une seule fois quand une réservation n\'est pas payée à temps', function (): void {
    Event::fake([ReservationLapsed::class]);
    [$order] = app(PlaceOrder::class)->handle(new OrderRequest('cal', $this->month->public_id, 'Afi Démo', 'afi@example.test', '+229 01 70 00 00 04', 'fr'), true);
    $alert = app(AlertLapsedReservations::class);

    expect($alert->handle(CarbonImmutable::parse('2026-12-12 09:59:00')))->toBe(0)
        ->and($alert->handle(CarbonImmutable::parse('2026-12-12 10:00:00')))->toBe(1)
        ->and($alert->handle(CarbonImmutable::parse('2026-12-12 12:00:00')))->toBe(0);
    Event::assertDispatchedTimes(ReservationLapsed::class, 1);
    Event::assertDispatched(ReservationLapsed::class, fn (ReservationLapsed $e): bool => $e->code === $order->code && $e->branch === 'Club Démo Calavi');
    // Rien n'est annulé : la réservation reste à encaisser.
    expect($order->refresh()->isReservation())->toBeTrue();
});

it('encaisse une réservation à la caisse puis la ferme quand l\'accès est vendu', function (): void {
    [$order] = app(PlaceOrder::class)->handle(new OrderRequest('cal', $this->month->public_id, 'Afi Démo', 'afi@example.test', '+229 01 70 00 00 05', 'fr'), true);
    $desk = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Manager, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);

    expect(collect(app(SiteTodos::class)->todos($this->branch->id))->firstWhere('key', 'site.reservations')?->count)->toBe(1);

    $page = Livewire::actingAs($desk)->test(OrderList::class)
        ->set('filter', 'reserved')
        ->assertSee($order->code)
        ->assertSee('Réservée, à payer')
        ->call('openCollect', $order->public_id)
        ->assertSet('collecting', true)
        ->assertSee('Ouvrir la caisse')
        ->set('clientChoice', 'new')
        ->call('collect');

    $order->refresh();
    expect($order->person_id)->not->toBeNull();
    $page->assertRedirect(route('sales.create', ['client' => app(Clients::class)->findById($order->person_id)?->code, 'offre' => $order->offer_code]));

    // La vente à la caisse ouvre le droit d'accès : la réservation est reçue.
    app(RecordSale::class)->handle(new NewSale($order->person_id, $this->branch->id, [new SaleLineInput($this->month->public_id, CarbonImmutable::parse('2026-12-10'))], [new PaymentInput(PaymentMethod::Cash, 15000)]));
    $order->refresh();
    expect($order->handled_at)->not->toBeNull()
        ->and($order->entitlement_id)->not->toBeNull()
        ->and(app(SiteTodos::class)->todos($this->branch->id))->toBe([]);

    expect(fn () => app(CollectReservation::class)->handle($order, null))->toThrow(OrderRefused::class, 'Cette commande n\'est pas une réservation à encaisser.');
});

it('ne range pas les réservations dans les commandes non payées', function (): void {
    app(PlaceOrder::class)->handle(new OrderRequest('cal', $this->month->public_id, 'Afi Démo', 'afi@example.test', '+229 01 70 00 00 06', 'fr'), true);
    $desk = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil2@example.test', Role::Manager, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);
    $code = SiteOrder::query()->sole()->code;

    Livewire::actingAs($desk)->test(OrderList::class)
        ->set('filter', 'pending')->assertDontSee($code)
        ->set('filter', 'reserved')->assertSee($code);
});

it('passe les réservations en revue chaque quart d\'heure', function (): void {
    Event::fake([ReservationLapsed::class]);
    app(PlaceOrder::class)->handle(new OrderRequest('cal', $this->month->public_id, 'Afi Démo', 'afi@example.test', '+229 01 70 00 00 07', 'fr'), true);
    CarbonImmutable::setTestNow('2026-12-13 10:00:00');

    $this->artisan('site:alert-reservations')->assertSuccessful();
    Event::assertDispatchedTimes(ReservationLapsed::class, 1);
});
