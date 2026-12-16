<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Actions\AddSalePayment;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Events\SaleRecorded;
use App\Modules\Sales\Events\SaleRefunded;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000', $this->other->id => '12000'], 1, DurationUnit::Month);
    $this->single = offerOnSale('Séance', OfferKind::Single, [$this->branch->id => '2000'], public: false);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @param  list<PaymentInput>  $payments
 */
function sell(object $test, array $payments, int $discount = 0, ?string $reason = null, ?int $branchId = null, ?array $offers = null): Sale
{
    $branchId ??= $test->branch->id;
    $lines = array_map(fn ($o) => new SaleLineInput($o->public_id, CarbonImmutable::parse('2026-12-10')), $offers ?? [$test->monthly]);

    return app(RecordSale::class)->handle(new NewSale($test->person->id, $branchId, $lines, $payments, $discount, $reason));
}

it('enregistre une vente : droit d\'accès ouvert, encaissement inscrit, vente payée', function (): void {
    Event::fake([SaleRecorded::class]);
    $sale = sell($this, [new PaymentInput(PaymentMethod::Cash, 10000), new PaymentInput(PaymentMethod::MobileMoney, 7000, 'MM-123')], offers: [$this->monthly, $this->single]);

    expect($sale->number)->toBe(1)
        ->and($sale->total_minor)->toBe(17000)
        ->and($sale->status())->toBe(SaleStatus::Paid)
        ->and($sale->lines)->toHaveCount(2)
        ->and($sale->payments->pluck('amount_minor')->all())->toBe([10000, 7000]);

    $entitlement = Entitlement::query()->findOrFail($sale->lines[0]->entitlement_id);
    expect($entitlement->source)->toBe(EntitlementSource::Desk)
        ->and($entitlement->source_ref)->toBe($sale->public_id)
        ->and($entitlement->statusOn(CarbonImmutable::parse('2026-12-10')))->toBe(EntitlementStatus::Active);
    Event::assertDispatched(SaleRecorded::class);
});

it('rend la monnaie en espèces et refuse un trop-perçu par un autre moyen', function (): void {
    $sale = sell($this, [new PaymentInput(PaymentMethod::MobileMoney, 5000), new PaymentInput(PaymentMethod::Cash, 20000)]);
    expect($sale->payments->pluck('amount_minor')->all())->toBe([5000, 10000])
        ->and($sale->paid()->amountMinor)->toBe(15000);

    expect(fn () => sell($this, [new PaymentInput(PaymentMethod::MobileMoney, 16000)]))
        ->toThrow(SaleRefused::class, 'dépasse ce qui est dû');
});

it('exige un paiement complet, sauf si la succursale autorise un reste à payer', function (): void {
    expect(fn () => sell($this, [new PaymentInput(PaymentMethod::Cash, 5000)]))->toThrow(SaleRefused::class, 'totalité');

    app(UpdateSetting::class)->handle('sales.allow_credit', true, SettingScope::Branch, $this->branch->id);
    $sale = sell($this, [new PaymentInput(PaymentMethod::Cash, 5000)]);
    expect($sale->status())->toBe(SaleStatus::Partial)->and($sale->balance()->amountMinor)->toBe(10000);

    expect(fn () => app(AddSalePayment::class)->handle($sale, new PaymentInput(PaymentMethod::Card, 10001)))->toThrow(SaleRefused::class);
    app(AddSalePayment::class)->handle($sale, new PaymentInput(PaymentMethod::Card, 10000));
    expect($sale->fresh()?->load('payments')->status())->toBe(SaleStatus::Paid);
});

it('plafonne la remise et en demande le motif', function (): void {
    expect(fn () => sell($this, [new PaymentInput(PaymentMethod::Cash, 10000)], 5000, 'Ami'))->toThrow(SaleRefused::class, '20 %')
        ->and(fn () => sell($this, [new PaymentInput(PaymentMethod::Cash, 12000)], 3000))->toThrow(SaleRefused::class, 'motif');

    $sale = sell($this, [new PaymentInput(PaymentMethod::Cash, 12000)], 3000, 'Fidélité');
    expect($sale->subtotal_minor)->toBe(15000)->and($sale->total_minor)->toBe(12000)->and($sale->discount_reason)->toBe('Fidélité');
});

it('rembourse par une écriture négative et annule les droits vendus', function (): void {
    Event::fake([SaleRefunded::class]);
    $sale = sell($this, [new PaymentInput(PaymentMethod::Cash, 15000)]);
    expect(fn () => app(RefundSale::class)->handle($sale, PaymentMethod::Cash, 'non'))->toThrow(SaleRefused::class);

    $sale = app(RefundSale::class)->handle($sale, PaymentMethod::Cash, 'Déménagement du client');
    expect($sale->status())->toBe(SaleStatus::Refunded)
        ->and($sale->payments->pluck('amount_minor')->all())->toBe([15000, -15000])
        ->and(Entitlement::query()->findOrFail($sale->lines[0]->entitlement_id)->cancelled_at)->not->toBeNull();
    Event::assertDispatched(SaleRefunded::class, fn (SaleRefunded $e): bool => $e->reference === 'CAL-000001' && $e->amountMinor === 15000);

    expect(fn () => app(RefundSale::class)->handle($sale, PaymentMethod::Cash, 'Encore une fois'))->toThrow(SaleRefused::class);
});

it('garde les encaissements en ajout seul', function (): void {
    $sale = sell($this, [new PaymentInput(PaymentMethod::Cash, 15000)]);
    $payment = SalePayment::query()->where('sale_id', $sale->id)->firstOrFail();
    expect(fn () => $payment->update(['amount_minor' => 1]))->toThrow(LogicException::class)
        ->and(fn () => $payment->delete())->toThrow(LogicException::class);
});

it('numérote les ventes par succursale et refuse une offre non vendue', function (): void {
    sell($this, [new PaymentInput(PaymentMethod::Cash, 15000)]);
    $second = sell($this, [new PaymentInput(PaymentMethod::Cash, 15000)]);
    $elsewhere = sell($this, [new PaymentInput(PaymentMethod::Cash, 12000)], branchId: $this->other->id);
    expect($second->number)->toBe(2)->and($elsewhere->number)->toBe(1)->and($elsewhere->reference('FID'))->toBe('FID-000001');

    expect(fn () => sell($this, [new PaymentInput(PaymentMethod::Cash, 2000)], branchId: $this->other->id, offers: [$this->single]))
        ->toThrow(SaleRefused::class);
});

it('vend depuis la caisse et cache la vente aux autres succursales', function (): void {
    $cashier = app(InviteStaff::class)->handle(new NewStaff('Caisse Démo', 'caisse@example.test', Role::Cashier, $this->branch->id));
    openDrawer($cashier->id, $this->branch->id);
    app(BranchContext::class)->set($this->branch->id);

    Livewire::actingAs($cashier)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->set('lines.0.offer', $this->monthly->public_id)
        ->set('payments.0.amount', '20000')
        ->assertSee('Monnaie à rendre')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('error', '')
        // Le ticket passe en « Encaissé » sur place : reçu, vente, ticket suivant.
        ->assertSee('Encaissé')
        ->assertSee('Vente CAL-000001 enregistrée.');

    $sale = Sale::query()->firstOrFail();
    expect($sale->paid()->amountMinor)->toBe(15000)->and($sale->created_by)->toBe($cashier->id);

    $this->actingAs($cashier)->get(route('sales.receipt', $sale->public_id))->assertOk()->assertSee('CAL-000001');
    $this->actingAs($cashier)->get(route('sales.show', $sale->public_id))->assertOk()->assertSee('Vente CAL-000001');
    $this->actingAs($cashier)->get(route('clients.show', $this->person->public_id))->assertOk()->assertSee('CAL-000001');

    app(BranchContext::class)->set(null);
    $manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->other->id));
    $this->actingAs($manager)->get(route('sales.show', $sale->public_id))->assertNotFound();
});

it('réserve la remise et le remboursement aux bons rôles', function (): void {
    $reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    openDrawer($reception->id, $this->branch->id);
    app(BranchContext::class)->set($this->branch->id);

    // L'accueil fait une remise jusqu'à sa part (10 %) ; au-delà, le gérant tape son code.
    Livewire::actingAs($reception)->test(SaleDesk::class, ['clientRef' => $this->person->code])
        ->set('lines.0.offer', $this->monthly->public_id)
        ->call('pickDiscount', 15)
        ->call('pickReason', 'loyal')
        ->call('save')
        ->assertSet('error', "Au-delà de 10\u{202F}%, la remise demande le code du gérant.");
    // Les frais d'inscription restent au gérant.
    Livewire::actingAs($reception)->test(SaleDesk::class)->call('toggleFee')->assertForbidden();
    Livewire::actingAs($coach)->test(SaleDesk::class)->assertForbidden();
});

it('ouvre la caisse sur le client et l\'offre à renouveler', function (): void {
    $reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);

    Livewire::actingAs($reception)->test(SaleDesk::class, ['clientRef' => $this->person->code, 'offerCode' => 'mensuel'])
        ->assertSet('personId', $this->person->id)
        ->assertSet('lines.0.offer', $this->monthly->public_id);

    // Une offre inconnue ou pas vendue ici laisse la ligne vide.
    Livewire::actingAs($reception)->test(SaleDesk::class, ['offerCode' => 'INCONNUE'])
        ->assertSet('lines.0.offer', '');
});
