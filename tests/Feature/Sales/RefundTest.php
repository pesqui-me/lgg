<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Actions\SetStationPin;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Inventory\Actions\ReceiveStock;
use App\Modules\Inventory\Actions\SaveProduct;
use App\Modules\Inventory\Data\ProductInput;
use App\Modules\Inventory\Data\ReceiptInput;
use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Queries\StockLevels;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Actions\CancelSale;
use App\Modules\Sales\Actions\RecordReceiptPrint;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSaleLines;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\RefundRequest;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Events\SaleCancelled;
use App\Modules\Sales\Events\SaleRefunded;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Journal\SalesJournal;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Livewire\SaleShow;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Models\SaleRefund;
use App\Modules\Sales\Queries\ReceiptSheet;
use App\Modules\Sales\Queries\SaleHistory;
use App\Modules\Sales\Queries\SaleReturns;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    // Mardi 15 décembre, 9 h 42 à Calavi.
    CarbonImmutable::setTestNow('2026-12-15 08:42:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel musculation', OfferKind::Membership, [$this->branch->id => '17500'], 1, DurationUnit::Month);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 02 31'));
    $this->water = app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '300', 2));
    $this->bar = app(SaveProduct::class)->handle(new ProductInput('Barre protéinée', ProductCategory::Supplement, '1000', 2));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->branch->id, $this->water->public_id, 10, '150'));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->branch->id, $this->bar->public_id, 5, '500'));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->desk2 = app(InviteStaff::class)->handle(new NewStaff('Bio Démo', 'accueil2@example.test', Role::Reception, $this->branch->id));
    openDrawer($this->manager->id, $this->branch->id);
    openDrawer($this->reception->id, $this->branch->id);
    app(SetStationPin::class)->handle($this->manager, '2580');
    app(BranchContext::class)->set($this->branch->id);
});

afterEach(function (): void {
    RateLimiter::clear('identity:approval-pin:'.test()->manager->id);
    CarbonImmutable::setTestNow();
});

/**
 * La vente des maquettes : Mensuel (à partir du ven. 18), 2 eaux, 1 barre, remise de 15 % accordée
 * par le gérant, 20 000 F en espèces, 3 765 F rendus. Total 16 235 F.
 *
 * @param  list<PaymentInput>|null  $payments
 */
function refundSale(object $test, ?array $payments = null): Sale
{
    return app(RecordSale::class)->handle(new NewSale(
        $test->person->id,
        $test->branch->id,
        [new SaleLineInput($test->monthly->public_id, CarbonImmutable::parse('2026-12-18'))],
        $payments ?? [new PaymentInput(PaymentMethod::Cash, 20000)],
        2865,
        'Client fidèle',
        products: [new SaleProductInput($test->water->public_id, 2), new SaleProductInput($test->bar->public_id)],
        discountApprovedBy: $test->manager->id,
    ), $test->reception->id);
}

function refundLine(Sale $sale, string $label): SaleLine
{
    return $sale->lines->firstOrFail(fn (SaleLine $l): bool => $l->label === $label);
}

function refundPlan(Sale $sale): SaleLine
{
    return $sale->lines->firstOrFail(fn (SaleLine $l): bool => $l->entitlement_id !== null);
}

function refundStock(object $test, Product $product): int
{
    return app(StockLevels::class)->in($test->branch->id, [$product->id])[$product->id] ?? 0;
}

function refundMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

describe('ce que vaut un retour', function (): void {
    it('reprend la remise ligne par ligne, sans perdre un franc', function (): void {
        $sale = refundSale($this);
        $lines = app(SaleReturns::class)->lines($sale);
        $water = $lines[refundLine($sale, 'Eau minérale 50 cl')->id];

        expect($sale->total_minor)->toBe(16235)
            ->and($sale->change_minor)->toBe(3765)
            ->and(array_sum(array_map(fn ($l) => $l->netMinor, $lines)))->toBe(16235)
            ->and($water->netMinor)->toBe(510)
            ->and($lines[refundLine($sale, 'Barre protéinée')->id]->netMinor)->toBe(850)
            ->and($lines[refundPlan($sale)->id]->netMinor)->toBe(14875)
            // Une eau sur deux : la moitié, arrondie à 5 F.
            ->and(app(SaleReturns::class)->valueOf($water, 1, 'XOF'))->toBe(255);
    });

    it('arrondit une partie de ligne à 5 F, et rend le solde exact avec la dernière unité', function (): void {
        app(UpdateSetting::class)->handle('sales.allow_credit', true, SettingScope::Branch, $this->branch->id);
        $sale = app(RecordSale::class)->handle(new NewSale(null, $this->branch->id, [], [new PaymentInput(PaymentMethod::Cash, 893)], 7, 'Erreur d\'étiquette',
            products: [new SaleProductInput($this->water->public_id, 3)]), $this->manager->id);
        $line = app(SaleReturns::class)->lines($sale)[$sale->lines->sole()->id];

        // 900 − 7 = 893 pour 3 : une vaut 297,67, arrondie à 300 ; deux, 595 ; les trois, 893.
        expect(app(SaleReturns::class)->valueOf($line, 1, 'XOF'))->toBe(300)
            ->and(app(SaleReturns::class)->valueOf($line, 2, 'XOF'))->toBe(595)
            ->and(app(SaleReturns::class)->valueOf($line, 3, 'XOF'))->toBe(893);
    });
});

describe('le remboursement par ligne', function (): void {
    it('rend une eau et la barre abîmée : l\'argent sort, l\'eau revient en stock, pas la barre', function (): void {
        Event::fake([SaleRefunded::class]);
        $sale = refundSale($this);
        $water = refundLine($sale, 'Eau minérale 50 cl');
        $bar = refundLine($sale, 'Barre protéinée');

        $refund = app(RefundSaleLines::class)->handle($sale, new RefundRequest(
            [$water->id => 1, $bar->id => 1],
            RefundReason::Defective,
            method: PaymentMethod::Cash,
            damaged: [$bar->id],
        ), $this->manager->id);

        $sale = $sale->fresh();
        expect($refund->value_minor)->toBe(1105)
            ->and($refund->amount_minor)->toBe(1105)
            ->and($refund->method)->toBe(PaymentMethod::Cash)
            ->and($refund->approved_by)->toBeNull()
            ->and($refund->lines->pluck('restocked', 'sale_line_id')->all())->toBe([$water->id => true, $bar->id => false])
            ->and($sale->payments->last()->amount_minor)->toBe(-1105)
            ->and($sale->payments->last()->sale_refund_id)->toBe($refund->id)
            ->and($sale->status())->toBe(SaleStatus::PartlyRefunded)
            ->and($sale->balance()->isZero())->toBeTrue()
            ->and($sale->refunded_at)->toBeNull()
            ->and(refundStock($this, $this->water))->toBe(9)
            ->and(refundStock($this, $this->bar))->toBe(4)
            // La formule n'est pas touchée.
            ->and(Entitlement::query()->findOrFail(refundPlan($sale)->entitlement_id)->cancelled_at)->toBeNull();
        Event::assertDispatched(SaleRefunded::class, fn (SaleRefunded $e): bool => $e->amountMinor === 1105 && $e->reason === 'Produit défectueux');
    });

    it('rend le reste ensuite : la formule est annulée, tout ce qui a été payé est rendu', function (): void {
        $sale = refundSale($this);
        $water = refundLine($sale, 'Eau minérale 50 cl');
        $plan = refundPlan($sale);
        app(RefundSaleLines::class)->handle($sale, new RefundRequest([$water->id => 1], RefundReason::Unhappy, method: PaymentMethod::Cash), $this->manager->id);

        $rest = app(RefundSaleLines::class)->handle($sale->fresh(), new RefundRequest(
            [$water->id => 1, $plan->id => 1, refundLine($sale, 'Barre protéinée')->id => 1],
            RefundReason::Other,
            'Déménagement du client',
            PaymentMethod::MobileMoney,
            'MM-0042',
        ), $this->manager->id);

        $sale = $sale->fresh();
        expect($rest->value_minor)->toBe(16235 - 255)
            ->and($rest->reference)->toBe('MM-0042')
            ->and(-$sale->payments->where('amount_minor', '<', 0)->sum('amount_minor'))->toBe(16235)
            ->and($sale->paid()->isZero())->toBeTrue()
            ->and($sale->status())->toBe(SaleStatus::Refunded)
            ->and($sale->refunded_at)->not->toBeNull()
            ->and($sale->refund_reason)->toBe('Déménagement du client')
            ->and(Entitlement::query()->findOrFail($plan->entitlement_id)->cancelled_at)->not->toBeNull()
            ->and(refundStock($this, $this->water))->toBe(10);

        expect(fn () => app(RefundSaleLines::class)->handle($sale, new RefundRequest([$water->id => 1], RefundReason::Unhappy, method: PaymentMethod::Cash), $this->manager->id))
            ->toThrow(SaleRefused::class, 'Cette vente a déjà été remboursée.');
    });

    it('demande le code d\'un gérant à l\'accueil, et garde qui l\'a tapé', function (): void {
        $sale = refundSale($this);
        $bar = refundLine($sale, 'Barre protéinée');
        $request = fn (?int $approvedBy): RefundRequest => new RefundRequest([$bar->id => 1], RefundReason::SaleError, method: PaymentMethod::Cash, approvedBy: $approvedBy);

        expect(fn () => app(RefundSaleLines::class)->handle($sale, $request(null), $this->reception->id))
            ->toThrow(SaleRefused::class, 'Un remboursement à l\'accueil demande le code d\'un gérant.')
            ->and(fn () => app(RefundSaleLines::class)->handle($sale, $request($this->desk2->id), $this->reception->id))
            ->toThrow(SaleRefused::class, 'code d\'un gérant');

        $refund = app(RefundSaleLines::class)->handle($sale, $request($this->manager->id), $this->reception->id);
        expect($refund->approved_by)->toBe($this->manager->id)
            ->and($refund->created_by)->toBe($this->reception->id);
    });

    it('refuse une quantité de trop, une formule coupée, rien de coché, un motif vide ou sans moyen', function (): void {
        $sale = refundSale($this);
        $water = refundLine($sale, 'Eau minérale 50 cl');
        $refund = fn (array $quantities, RefundReason $why = RefundReason::Unhappy, ?PaymentMethod $method = PaymentMethod::Cash, string $text = '') => fn () => app(RefundSaleLines::class)
            ->handle($sale, new RefundRequest($quantities, $why, $text, $method), $this->manager->id);

        expect($refund([$water->id => 3]))->toThrow(SaleRefused::class, 'Cette quantité ne peut pas être rendue')
            ->and($refund([999999 => 1]))->toThrow(SaleRefused::class, 'Cette quantité ne peut pas être rendue')
            ->and($refund([$water->id => 0]))->toThrow(SaleRefused::class, 'Cochez au moins une ligne à rendre.')
            ->and($refund([$water->id => 1], RefundReason::Other, text: 'non'))->toThrow(SaleRefused::class, 'Indiquez un motif')
            ->and($refund([$water->id => 1], method: null))->toThrow(SaleRefused::class, 'Choisissez par où l\'argent sort.')
            ->and($refund([$water->id => 1], method: PaymentMethod::Online))->toThrow(SaleRefused::class, 'Choisissez par où l\'argent sort.')
            ->and(SaleRefund::query()->count())->toBe(0);
    });

    it('ne rend pas d\'argent pour ce qui n\'était pas payé : le reste dû baisse', function (): void {
        app(UpdateSetting::class)->handle('sales.allow_credit', true, SettingScope::Branch, $this->branch->id);
        $sale = refundSale($this, [new PaymentInput(PaymentMethod::Cash, 10000)]);
        expect($sale->balance()->amountMinor)->toBe(6235);

        $refund = app(RefundSaleLines::class)->handle($sale, new RefundRequest([refundLine($sale, 'Barre protéinée')->id => 1], RefundReason::SaleError), $this->manager->id);

        $sale = $sale->fresh();
        expect($refund->value_minor)->toBe(850)
            ->and($refund->amount_minor)->toBe(0)
            ->and($refund->method)->toBeNull()
            ->and($sale->payments)->toHaveCount(1)
            ->and($sale->balance()->amountMinor)->toBe(6235 - 850);
    });
});

describe('l\'annulation dans les 15 minutes', function (): void {
    it('laisse le vendeur annuler sans code : tout est rendu par où c\'est entré', function (): void {
        Event::fake([SaleCancelled::class, SaleRefunded::class]);
        $sale = refundSale($this, [new PaymentInput(PaymentMethod::MobileMoney, 6235), new PaymentInput(PaymentMethod::Cash, 10000)]);
        CarbonImmutable::setTestNow('2026-12-15 08:56:00');

        $cancel = app(CancelSale::class)->handle($sale, RefundReason::Mistake, '', $this->reception->id);

        $sale = $sale->fresh();
        expect($cancel->isCancel())->toBeTrue()
            ->and($cancel->method)->toBeNull()
            ->and($cancel->amount_minor)->toBe(16235)
            ->and($sale->payments->where('amount_minor', '<', 0)->map(fn ($p) => [$p->method->value, $p->amount_minor])->values()->all())->toBe([['mobile_money', -6235], ['cash', -10000]])
            ->and($sale->status())->toBe(SaleStatus::Cancelled)
            ->and(refundStock($this, $this->water))->toBe(10)
            ->and(refundStock($this, $this->bar))->toBe(5)
            ->and(Entitlement::query()->findOrFail(refundPlan($sale)->entitlement_id)->cancelled_at)->not->toBeNull();
        Event::assertDispatched(SaleCancelled::class, fn (SaleCancelled $e): bool => $e->reason === 'Erreur de saisie' && $e->cancelledBy === $this->reception->id);
        Event::assertNotDispatched(SaleRefunded::class);
    });

    it('refuse après 15 minutes, à un autre que le vendeur, ou après un remboursement', function (): void {
        $sale = refundSale($this);
        $cancel = fn (?int $by) => fn () => app(CancelSale::class)->handle($sale->fresh(), RefundReason::ChangedMind, '', $by);

        expect($cancel($this->desk2->id))->toThrow(SaleRefused::class, 'Seule la personne qui a encaissé')
            ->and($cancel(null))->toThrow(SaleRefused::class, 'Seule la personne qui a encaissé');

        CarbonImmutable::setTestNow('2026-12-15 08:57:00');
        expect($cancel($this->reception->id))->toThrow(SaleRefused::class, 'Plus de 15 minutes');

        CarbonImmutable::setTestNow('2026-12-15 08:50:00');
        app(RefundSaleLines::class)->handle($sale, new RefundRequest([refundLine($sale, 'Barre protéinée')->id => 1], RefundReason::Defective, method: PaymentMethod::Cash), $this->manager->id);
        expect($cancel($this->reception->id))->toThrow(SaleRefused::class, 'déjà un remboursement');
    });
});

describe('la page de la vente', function (): void {
    it('rembourse à l\'accueil avec le code du gérant, puis le montre dans l\'historique', function (): void {
        $sale = refundSale($this);
        $water = refundLine($sale, 'Eau minérale 50 cl');
        CarbonImmutable::setTestNow('2026-12-15 09:31:00');

        $page = Livewire::actingAs($this->reception)->test(SaleShow::class, ['sale' => $sale->public_id])
            ->assertSeeText('Rembourser')
            ->assertSeeText('L\'annulation sans code était possible jusqu\'à 09:57.')
            ->call('openRefund')
            ->assertSet('refunding', true)
            ->assertSet('refundMethod', 'cash')
            ->assertSeeText('Cochez ce qui est rendu. La remise de 15 % est reprise sur chaque ligne.')
            ->call('toggleLine', refundPlan($sale)->id)
            ->assertSeeText('Elle commence le ven. 18 déc. : elle est annulée.')
            ->call('toggleLine', refundPlan($sale)->id)
            ->assertSet('picks', [])
            ->call('toggleLine', $water->id)
            ->assertSet('picks', [$water->id => 2])
            ->call('lessLine', $water->id)
            ->assertSeeText('1 / 2')
            ->assertSeeText('Rembourser '.refundMoney(255))
            ->call('pickWhy', 'unhappy')
            ->assertSeeText('Code du gérant')
            ->set('approverId', (string) $this->manager->id)
            ->set('approverPin', '0000')
            ->call('refund')
            ->assertSet('refunding', true)
            ->assertNotSet('approvalError', '');
        expect(SaleRefund::query()->count())->toBe(0);

        $page->set('approverPin', '2580')
            ->call('refund')
            ->assertSet('refunding', false)
            ->assertSet('error', '')
            ->assertSeeText('Remboursement de '.refundMoney(255).' en espèces')
            ->assertSeeText('Remboursée en partie')
            ->assertSeeText('Remboursé : 1 sur 2')
            ->assertSeeText('Remboursé '.refundMoney(255).' en espèces par Aïcha Démo : Eau minérale 50 cl (remis en stock). Motif : Client insatisfait. Code de Rachid Démo.');

        expect(SaleRefund::query()->sole()->approved_by)->toBe($this->manager->id);
    });

    it('ne demande rien au gérant et annule pour le vendeur dans les 15 minutes', function (): void {
        $sale = refundSale($this);

        Livewire::actingAs($this->manager)->test(SaleShow::class, ['sale' => $sale->public_id])
            ->call('openRefund')
            ->assertSeeText('Vous êtes gérant : aucun code demandé.')
            ->assertDontSeeText('Annuler la vente');

        Livewire::actingAs($this->reception)->test(SaleShow::class, ['sale' => $sale->public_id])
            ->assertSeeText('Vous pouvez annuler cette vente sans code jusqu\'à 09:57.')
            ->call('openCancel')
            ->assertSeeText('Tout est rendu : '.refundMoney(16235).' au client')
            ->call('cancel')
            ->assertSet('error', 'Choisissez un motif.')
            ->call('pickCancelWhy', 'changed_mind')
            ->call('cancel')
            ->assertSet('error', '')
            ->assertSeeText('Vente annulée')
            ->assertSeeText('Rendez '.refundMoney(16235).' en espèces au client.')
            ->assertSeeText('Annulée par Aïcha Démo : '.refundMoney(16235).' rendus en espèces. Motif : Le client a changé d\'avis.');

        expect($sale->fresh()->status())->toBe(SaleStatus::Cancelled);
    });

    it('refuse le remboursement à qui ne vend pas', function (): void {
        $sale = refundSale($this);
        $coach = app(InviteStaff::class)->handle(new NewStaff('Ulrich Démo', 'coach@example.test', Role::Coach, $this->branch->id));

        Livewire::actingAs($coach)->test(SaleShow::class, ['sale' => $sale->public_id])->assertForbidden();
    });
});

it('annule à la caisse, depuis l\'écran « Encaissé »', function (): void {
    Livewire::actingAs($this->reception)->test(SaleDesk::class)
        ->call('passBy')
        ->call('addProduct', $this->bar->public_id)
        ->call('save')
        ->assertSeeText('Une erreur ? La vente s\'annule ici sans code jusqu\'à 09:57.')
        ->call('openCancel')
        ->call('pickCancelWhy', 'mistake')
        ->call('cancelSale')
        ->assertSet('cancelError', '')
        ->assertSeeText('Vente annulée')
        ->assertSeeText('À rendre : '.refundMoney(1000).' en espèces')
        ->assertSeeText('La vente CAL-000001 reste dans l\'historique, « Annulée ».')
        ->call('newSale')
        ->assertSet('cancelling', false);

    expect(Sale::query()->sole()->status())->toBe(SaleStatus::Cancelled)
        ->and(refundStock($this, $this->bar))->toBe(5);
});

it('raconte la vente : remise accordée, encaissement, reçu, retours', function (): void {
    $sale = refundSale($this);
    app(RecordReceiptPrint::class)->handle($sale, $this->reception->id);
    CarbonImmutable::setTestNow('2026-12-16 09:31:00');
    app(RefundSaleLines::class)->handle($sale, new RefundRequest([refundLine($sale, 'Barre protéinée')->id => 1], RefundReason::Defective, method: PaymentMethod::Cash, damaged: [refundLine($sale, 'Barre protéinée')->id]), $this->manager->id);

    $history = app(SaleHistory::class)->for($sale->fresh(), 'Africa/Porto-Novo', 'fr', 'koffi@example.test');

    expect(array_column($history, 'text'))->toBe([
        'Remise de 15 % accordée par Rachid Démo.',
        'Encaissée par Aïcha Démo : '.refundMoney(20000).' en espèces, '.refundMoney(3765).' rendus.',
        'Reçu imprimé par Aïcha Démo.',
        'Remboursé '.refundMoney(850).' en espèces par Rachid Démo : Barre protéinée (abîmé, pas remis en stock). Motif : Produit défectueux.',
    ])->and($history[0]['time'])->toBe('09:42')
        ->and($history[3]['time'])->toBe('16 déc. 10:31');
});

it('montre les retours sur le reçu et dans le journal du client', function (): void {
    $sale = refundSale($this);
    $water = refundLine($sale, 'Eau minérale 50 cl');
    app(RefundSaleLines::class)->handle($sale, new RefundRequest([$water->id => 1], RefundReason::Unhappy, method: PaymentMethod::Cash), $this->manager->id);

    $receipt = app(ReceiptSheet::class)->for($sale->fresh(), 'fr');
    $line = collect($receipt->lines)->firstWhere('label', 'Eau minérale 50 cl');
    expect($line['sub'])->toContain('Remboursé : 1 sur 2')
        ->and($receipt->refunded)->toBeFalse()
        ->and(collect($receipt->payments)->last())->toBe(['label' => 'Remboursement', 'amount' => '−'.refundMoney(255)]);

    $journal = app(SalesJournal::class)->entries($this->person->id, 10);
    expect(collect($journal)->map(fn ($e) => $e->text)->all())->toContain('Remboursement de '.refundMoney(255).' sur la vente CAL-000001');
});
