<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SaveOfferRate;
use App\Modules\Catalog\Actions\SavePromotion;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Data\PromotionInput;
use App\Modules\Catalog\Data\RateInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\PromotionDiscount;
use App\Modules\Catalog\Enums\RateAudience;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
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
use App\Modules\Site\Actions\ActivateOrder;
use App\Modules\Site\Actions\PlaceOrder;
use App\Modules\Site\Data\OrderRequest;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Livewire\OrderList;
use App\Modules\Site\Livewire\Purchase;
use App\Modules\Site\Mail\OrderReceiptMail;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2, 'modules' => ['online_payments']]);
    config(['payments.fedapay' => ['sandbox' => true, 'secret_key' => 'sk_test_demo', 'webhook_secret' => 'wh']]);
    app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->offer = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Illimité'], OfferKind::Membership, [
        new DurationInput(1, DurationUnit::Month, prices: [$this->branch->id => '15000']),
        new DurationInput(3, DurationUnit::Month, prices: [$this->branch->id => '40500']),
    ], description: ['fr' => 'Toutes les machines et tous les cours.']));
    $this->month = $this->offer->durations()->where('duration_value', 1)->value('public_id');
    $this->quarter = $this->offer->durations()->where('duration_value', 3)->value('public_id');
    $this->trial = offerOnSale('Découverte', OfferKind::Trial, [$this->branch->id => '2000'], 7, DurationUnit::Day);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function siteMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

function siteBuy(string $club, string $offer, string $phone, ?string $code = null): Testable
{
    $page = Livewire::test(Purchase::class, ['club' => $club, 'offer' => $offer]);
    if ($code !== null) {
        $page->set('codeInput', $code)->call('applyCode');
    }

    return $page->call('openSheet')
        ->set('name', 'Client Démo')
        ->set('email', 'client@example.test')
        ->set('phone', $phone)
        ->call('submit');
}

/** Un client déjà venu : il a acheté cette durée au comptoir, au prix payé. */
function siteClientWith(object $test, string $durationPublicId, int $paid, string $phone): int
{
    $person = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', $phone));
    app(RecordSale::class)->handle(new NewSale($person->id, $test->branch->id, [new SaleLineInput($durationPublicId, CarbonImmutable::parse('2026-11-01'))], [new PaymentInput(PaymentMethod::Cash, $paid)]));

    return $person->id;
}

it('regroupe les durées d\'une offre sur une carte, au plus bas prix par mois', function (): void {
    $this->get('/clubs/cal?lang=fr')->assertOk()
        ->assertSee('Illimité')
        ->assertSee('1 mois · 3 mois')
        ->assertSee(siteMoney(13500))
        ->assertSee('par mois')
        ->assertSee(route('site.purchase', ['club' => 'cal', 'offer' => $this->offer->public_id]))
        // La découverte se vend aussi en ligne.
        ->assertSee('Découverte');
});

it('fait choisir la durée et montre le prix final, ce qu\'il fait gagner et pourquoi', function (): void {
    app(SaveOfferRate::class)->handle($this->offer, new RateInput(RateAudience::Proof, null, 'student_card', ['fr' => 'Étudiants'], [$this->month => '12500', $this->quarter => '']));

    Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $this->offer->public_id])
        ->assertSet('duration', $this->month)
        ->assertSee('Choisissez la durée')
        ->assertSee('−10'."\u{202F}".'%')
        ->assertSee(siteMoney(13500).'/mois')
        ->assertSee('Pour 1 mois, sans engagement')
        ->assertSee('Toutes les machines et tous les cours.')
        ->assertSee('Pause possible')
        ->assertSee('Accès au club Club Démo Calavi')
        ->assertSee('Tarif réservé (Étudiants) ? Il s\'applique à l\'accueil, sur justificatif.')
        ->call('pick', $this->quarter)
        ->assertSet('duration', $this->quarter)
        ->assertSee('Pour 3 mois, soit '.siteMoney(13500).' par mois')
        ->assertSee('vous économisez '.siteMoney(4500))
        ->assertSee('Illimité · 3 mois · Club Démo Calavi')
        ->call('pick', 'inconnue')
        ->assertSet('duration', $this->quarter);
});

it('vend la découverte en ligne aux nouveaux venus seulement', function (): void {
    // Un contact inconnu : la commande part au paiement.
    siteBuy('cal', $this->trial->public_id, '+229 01 00 00 01')->assertHasNoErrors()->assertRedirect();
    expect(SiteOrder::query()->count())->toBe(1);

    // Le même téléphone qu'un client déjà abonné : refusé avant le paiement.
    siteClientWith($this, $this->month, 15000, '+229 01 00 00 02');
    siteBuy('cal', $this->trial->public_id, '+229 01 00 00 02')
        ->assertNoRedirect()
        ->assertSee('La découverte est réservée aux personnes qui ne sont jamais venues au club.');
    expect(SiteOrder::query()->count())->toBe(1);
});

it('réserve une découverte offerte sans paiement, et envoie le reçu', function (): void {
    $free = offerOnSale('Séance d\'essai', OfferKind::Trial, [$this->branch->id => '0'], 1, DurationUnit::Day);

    $this->get('/clubs/cal?lang=fr')->assertOk()->assertSee('Séance d\'essai')->assertSee('Offerte');
    Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $free->public_id])
        ->assertSee('Offerte')
        ->assertSee('Réserver')
        ->call('openSheet')
        ->assertSee('Réserver : c\'est offert')
        ->assertSee('Confirmer la réservation');

    siteBuy('cal', $free->public_id, '+229 01 00 00 07')->assertHasNoErrors()->assertRedirect();
    $order = SiteOrder::query()->sole();
    expect($order->isPaid())->toBeTrue()
        ->and($order->payment_public_id)->toBeNull()
        ->and($order->amount->isZero())->toBeTrue();
    Mail::assertSent(OrderReceiptMail::class);
});

it('affiche la page de commande d\'une découverte réservée', function (): void {
    $free = offerOnSale('Séance d\'essai', OfferKind::Trial, [$this->branch->id => '0'], 1, DurationUnit::Day);
    [$order] = app(PlaceOrder::class)->handle(new OrderRequest('cal', $free->public_id, 'Client Démo', 'client@example.test', '+229 01 00 00 08', 'fr'));

    $this->get(route('site.order', $order).'?lang=fr')->assertOk()
        ->assertSee('Réservation confirmée')
        ->assertSee('Offert')
        ->assertSee($order->code);
});

it('affiche une promotion « nouveaux clients » en ligne et la vérifie à la commande', function (): void {
    $promo = app(SavePromotion::class)->handle(new PromotionInput(['fr' => 'Bienvenue'], [$this->month], PromotionDiscount::Percent, '20', '2026-12-01', '2026-12-31', PromotionAudience::NewClients, [$this->branch->id]));

    Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $this->month])
        ->assertSee('Bienvenue −20')
        ->assertSee('Réservée aux nouveaux clients : votre téléphone et votre e-mail sont vérifiés à la commande.')
        ->assertSee(siteMoney(12000));

    // Un ancien client : refusé, il voit son prix sans la promotion et peut payer.
    siteClientWith($this, $this->month, 15000, '+229 01 00 00 03');
    $page = siteBuy('cal', $this->month, '+229 01 00 00 03')
        ->assertSee('Bienvenue −20'."\u{202F}".'% est réservée aux nouveaux clients. Voici votre prix sans elle.')
        ->assertSet('returning', true)
        ->assertSee('Payer '.siteMoney(15000));
    expect(SiteOrder::query()->count())->toBe(0);
    $page->call('submit')->assertRedirect();
    expect(SiteOrder::query()->sole()->amount_minor)->toBe(15000);

    // Un nouveau venu : la promotion part avec la commande.
    siteBuy('cal', $this->month, '+229 01 00 00 04')->assertRedirect();
    expect(SiteOrder::query()->latest('id')->firstOrFail()->price_rule)->toBe('promo:'.$promo->public_id);
});

it('laisse l\'accueil voir l\'écart et accorder quand même une promotion « nouveaux clients »', function (): void {
    $promo = app(SavePromotion::class)->handle(new PromotionInput(['fr' => 'Bienvenue'], [$this->month], PromotionDiscount::Percent, '20', '2026-12-01', '2026-12-31', PromotionAudience::NewClients, [$this->branch->id]));
    $order = SiteOrder::query()->create([
        'code' => 'ABC234', 'branch_id' => $this->branch->id, 'offer_public_id' => $this->month, 'offer_code' => 'ILLIMITE-1M',
        'offer_name' => 'Illimité · 1 mois', 'amount' => Money::of(12000, 'XOF'), 'list_price_minor' => 15000,
        'price_rule' => 'promo:'.$promo->public_id, 'price_label' => 'Bienvenue −20 %',
        'customer_name' => 'Kossi Démo', 'customer_email' => 'kossi@example.test', 'customer_phone' => '+229 01 66 00 00 09', 'locale' => 'fr', 'paid_at' => now(),
    ]);
    // Il était déjà venu, avec un autre numéro.
    $former = siteClientWith($this, $this->quarter, 40500, '+229 01 00 00 05');
    $ref = app(Clients::class)->findById($former)?->publicId;

    expect(fn () => app(ActivateOrder::class)->handle($order, $ref, CarbonImmutable::parse('2026-12-12')))
        ->toThrow(OrderRefused::class, 'Écart : '.siteMoney(3000));

    $desk = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Manager, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);
    Livewire::actingAs($desk)->test(OrderList::class)
        ->call('openActivation', $order->public_id)
        ->set('clientChoice', $ref)
        ->call('activate')
        ->assertSet('confirmAnyway', true)
        ->assertSee('Accorder la promotion et activer')
        ->call('activate', true)
        ->assertSet('activating', null);

    expect($order->refresh()->person_id)->toBe($former)->and($order->entitlement_id)->not->toBeNull();
});
