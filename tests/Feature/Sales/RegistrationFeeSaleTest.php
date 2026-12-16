<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\SavePromotion;
use App\Modules\Catalog\Actions\SetRegistrationFee;
use App\Modules\Catalog\Data\PromotionInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\PromotionDiscount;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLine;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->month = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000'], 1, DurationUnit::Month);
    $this->trial = offerOnSale('Découverte', OfferKind::Trial, [$this->branch->id => '2000'], 7, DurationUnit::Day);
    $this->single = offerOnSale('Séance', OfferKind::Single, [$this->branch->id => '2000'], public: false);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01'));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    openDrawer($this->manager->id, $this->branch->id);
    openDrawer($this->reception->id, $this->branch->id);
    app(BranchContext::class)->set($this->branch->id);
    app(SetRegistrationFee::class)->handle($this->branch->id, true, '5000');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function feeMoneyFr(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

/**
 * @param  list<OfferDuration>  $offers
 */
function feeSale(object $test, array $offers, int $paid, int $discount = 0, bool $skipFee = false, ?int $personId = null): Sale
{
    $lines = array_map(fn (OfferDuration $o) => new SaleLineInput($o->public_id, CarbonImmutable::parse('2026-12-10')), $offers);

    return app(RecordSale::class)->handle(new NewSale(
        $personId ?? $test->person->id,
        $test->branch->id,
        $lines,
        $paid > 0 ? [new PaymentInput(PaymentMethod::Cash, $paid)] : [],
        $discount,
        $discount > 0 ? 'Fidèle depuis 2019' : null,
        skipFee: $skipFee,
    ));
}

it('ajoute les frais d\'inscription à la première vente d\'un nouveau client, sur une ligne à part', function (): void {
    $sale = feeSale($this, [$this->month], 20000);

    expect($sale->total_minor)->toBe(20000)
        ->and($sale->subtotal_minor)->toBe(20000)
        ->and($sale->balance()->amountMinor)->toBe(0)
        ->and($sale->lines)->toHaveCount(2);
    $fee = $sale->lines->first(fn (SaleLine $l): bool => $l->isRegistrationFee());
    expect($fee->label)->toBe('Frais d\'inscription')
        ->and($fee->total_minor)->toBe(5000)
        ->and($fee->price_rule)->toBe(SaleLine::FEE)
        ->and($fee->offer_code)->toBe('')
        ->and($fee->entitlement_id)->toBeNull()
        ->and($fee->starts_on)->toBeNull();

    // Payer seulement l'offre ne suffit pas.
    $other = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 02'));
    expect(fn () => feeSale($this, [$this->month], 15000, personId: $other->id))->toThrow(SaleRefused::class);
});

it('ne demande pas de frais à un client qui a déjà eu un abonnement, ni pour une découverte ou une séance', function (): void {
    feeSale($this, [$this->month], 20000);
    $again = feeSale($this, [$this->month], 15000);
    expect($again->total_minor)->toBe(15000)->and($again->lines)->toHaveCount(1);

    $newcomer = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 02'));
    $trial = feeSale($this, [$this->trial, $this->single], 4000, personId: $newcomer->id);
    expect($trial->total_minor)->toBe(4000)->and($trial->lines)->toHaveCount(2)
        ->and($trial->lines->contains(fn (SaleLine $l): bool => $l->isRegistrationFee()))->toBeFalse();
});

it('garde la remise de l\'accueil sur les offres, sans toucher aux frais', function (): void {
    // 10 % de 15 000 = 1 500 ; le plafond de 20 % se compte sur 15 000, pas sur 20 000.
    $sale = feeSale($this, [$this->month], 18500, 1500);
    expect($sale->discount_minor)->toBe(1500)->and($sale->total_minor)->toBe(18500);

    $other = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 02'));
    expect(fn () => feeSale($this, [$this->month], 16500, 3500, personId: $other->id))->toThrow(SaleRefused::class, 'La remise dépasse 20');
});

it('laisse l\'accueil ne pas compter les frais d\'un client déjà inscrit, et le garde sur le reçu', function (): void {
    $sale = feeSale($this, [$this->month], 15000, skipFee: true);

    $fee = $sale->lines->first(fn (SaleLine $l): bool => $l->isRegistrationFee());
    expect($sale->total_minor)->toBe(15000)
        ->and($fee->total_minor)->toBe(0)
        ->and($fee->list_price_minor)->toBe(5000)
        ->and($fee->price_rule)->toBe(SaleLine::FEE_SKIPPED)
        ->and($fee->price_label)->toBe('Non comptés : déjà inscrit');

    $this->actingAs($this->manager)->get(route('sales.receipt', $sale->public_id))->assertOk()
        ->assertSee('Frais d\'inscription')
        ->assertSee('Non comptés : déjà inscrit (au lieu de '.feeMoneyFr(5000).')');
});

it('offre les frais quand la promotion retenue les offre', function (): void {
    $promo = app(SavePromotion::class)->handle(new PromotionInput(['fr' => 'Bienvenue'], [$this->month->public_id], PromotionDiscount::Percent, '10', '2026-12-01', '2026-12-31', PromotionAudience::NewClients, [$this->branch->id], waivesFee: true));
    $sale = feeSale($this, [$this->month], 13500);

    $fee = $sale->lines->first(fn (SaleLine $l): bool => $l->isRegistrationFee());
    expect($sale->total_minor)->toBe(13500)
        ->and($fee->total_minor)->toBe(0)
        ->and($fee->price_rule)->toBe(SaleLine::FEE.':promo:'.$promo->public_id)
        ->and($fee->price_label)->toBe('Offerts · Bienvenue');
});

it('rembourse les frais avec la vente', function (): void {
    $sale = feeSale($this, [$this->month], 20000);
    app(RefundSale::class)->handle($sale, PaymentMethod::Cash, 'Erreur de saisie', $this->manager->id);

    expect($sale->fresh()->refunded_at)->not->toBeNull()
        ->and((int) $sale->payments()->sum('amount_minor'))->toBe(0);
});

it('montre les frais au ticket, et seuls ceux qui font des remises peuvent ne pas les compter', function (): void {
    $desk = Livewire::actingAs($this->manager)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->call('pickOffer', $this->month->offer->public_id)
        ->assertSee('Frais d\'inscription')
        ->assertSee('Nouveau client : payés une fois, avec son premier abonnement ou carnet.')
        ->assertSee('Encaisser '.feeMoneyFr(20000))
        ->call('toggleFee')
        ->assertSee('Non comptés : client déjà inscrit.')
        ->assertSee('Encaisser '.feeMoneyFr(15000))
        ->call('toggleFee')
        ->assertSee('Encaisser '.feeMoneyFr(20000))
        ->call('toggleFee')
        ->call('save')
        ->assertSet('error', '');
    $sale = Sale::query()->sole();
    expect($sale->total_minor)->toBe(15000);
    // Le résumé de la vente dit pourquoi les frais sont à 0.
    $desk->assertSee('Encaissé')->assertSee('Non comptés : déjà inscrit');

    // Un ancien client : pas de ligne de frais.
    Livewire::actingAs($this->manager)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->call('pickOffer', $this->month->offer->public_id)
        ->assertDontSee('Frais d\'inscription')
        ->assertSee('Encaisser '.feeMoneyFr(15000));

    // L'accueil sans droit de remise voit les frais, sans pouvoir les retirer.
    $other = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 02'));
    Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $other->code])
        ->call('pickOffer', $this->month->offer->public_id)
        ->assertSee('Frais d\'inscription')
        ->assertDontSee('Déjà inscrit ? Ne pas les compter')
        ->call('toggleFee')
        ->assertForbidden();
});
