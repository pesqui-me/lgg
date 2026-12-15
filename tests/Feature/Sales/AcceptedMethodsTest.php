<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Inventory\Actions\ReceiveStock;
use App\Modules\Inventory\Actions\SaveProduct;
use App\Modules\Inventory\Data\ProductInput;
use App\Modules\Inventory\Data\ReceiptInput;
use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Actions\AddSalePayment;
use App\Modules\Sales\Actions\PayTab;
use App\Modules\Sales\Actions\PutOnTab;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\SaveAcceptedMethod;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Livewire\SaleShow;
use App\Modules\Sales\Livewire\SalesSettings;
use App\Modules\Sales\Livewire\TabBoard;
use App\Modules\Sales\Queries\AcceptedMethods;
use App\Modules\Sales\Queries\Tabs;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-15 08:42:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->water = app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '300', 2));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->branch->id, $this->water->public_id, 50, '100'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    $this->fafa = app(RegisterClient::class)->handle(new ClientInput('Fafa', 'Démo', '+229 01 97 00 02 31', 'fafa@example.test'));
    app(BranchContext::class)->set($this->branch->id);
    openDrawer($this->reception->id, $this->branch->id);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return list<string> */
function acceptedHere(int $branchId): array
{
    return array_map(fn (PaymentMethod $m): string => $m->value, app(AcceptedMethods::class)->forBranch($branchId));
}

describe('les moyens acceptés par salle', function (): void {
    it('sont tous acceptés au départ, se coupent salle par salle et en gardent toujours un', function (): void {
        $save = app(SaveAcceptedMethod::class);
        expect(acceptedHere($this->branch->id))->toBe(['cash', 'mobile_money', 'card', 'transfer']);

        $save->handle($this->branch->id, PaymentMethod::Card, false, $this->director->id);
        $save->handle($this->branch->id, PaymentMethod::Cash, false, $this->director->id);
        expect(acceptedHere($this->branch->id))->toBe(['mobile_money', 'transfer'])
            ->and(acceptedHere($this->other->id))->toBe(['cash', 'mobile_money', 'card', 'transfer'])
            ->and(app(AcceptedMethods::class)->first($this->branch->id))->toBe(PaymentMethod::MobileMoney)
            ->and(app(AcceptedMethods::class)->second($this->branch->id))->toBe(PaymentMethod::MobileMoney)
            ->and(app(AcceptedMethods::class)->accepts($this->branch->id, PaymentMethod::Online))->toBeTrue();

        $save->handle($this->branch->id, PaymentMethod::Transfer, false);
        expect(fn () => $save->handle($this->branch->id, PaymentMethod::MobileMoney, false))->toThrow(SaleRefused::class, 'Gardez au moins un moyen de paiement dans la salle.')
            ->and(fn () => $save->handle($this->branch->id, PaymentMethod::Online, true))->toThrow(SaleRefused::class, "Ce moyen de paiement n'est pas proposé au comptoir.");

        $save->handle($this->branch->id, PaymentMethod::Cash, true);
        expect(acceptedHere($this->branch->id))->toBe(['cash', 'mobile_money']);
    });

    it('refusent à l\'encaissement un moyen que la salle ne prend pas', function (): void {
        app(SaveAcceptedMethod::class)->handle($this->branch->id, PaymentMethod::Card, false);
        $refused = "Cette salle n'accepte pas ce moyen de paiement : Carte.";
        $water = [new SaleProductInput($this->water->public_id, 2)];

        // À la vente.
        expect(fn () => app(RecordSale::class)->handle(new NewSale(null, $this->branch->id, [], [new PaymentInput(PaymentMethod::Card, 600)], products: $water), $this->reception->id))
            ->toThrow(SaleRefused::class, $refused);

        // Sur une vente qui reste à payer.
        app(UpdateSetting::class)->handle('sales.allow_credit', true, SettingScope::Branch, $this->branch->id);
        $sale = app(RecordSale::class)->handle(new NewSale($this->fafa->id, $this->branch->id, [], [], products: $water), $this->reception->id);
        expect(fn () => app(AddSalePayment::class)->handle($sale, new PaymentInput(PaymentMethod::Card, 600), $this->reception->id))->toThrow(SaleRefused::class, $refused);
        app(AddSalePayment::class)->handle($sale, new PaymentInput(PaymentMethod::MobileMoney, 600, 'MM-1'), $this->reception->id);

        // Sur l'ardoise.
        app(PutOnTab::class)->handle(new NewSale($this->fafa->id, $this->branch->id, [], [], products: $water), $this->reception->id);
        $tab = app(Tabs::class)->open($this->fafa->id, $this->branch->id);
        expect($tab)->not->toBeNull();
        expect(fn () => app(PayTab::class)->handle($tab, new PaymentInput(PaymentMethod::Card, 600), $this->reception->id))->toThrow(SaleRefused::class, $refused);

        // L'autre salle prend toujours la carte.
        app(BranchContext::class)->set($this->other->id);
        app(ReceiveStock::class)->handle(new ReceiptInput($this->other->id, $this->water->public_id, 10, '100'));
        $there = app(RecordSale::class)->handle(new NewSale(null, $this->other->id, [], [new PaymentInput(PaymentMethod::Card, 600)], products: $water), $this->reception->id);
        expect($there->payments()->count())->toBe(1);
    });

    it('ne sont proposés à la caisse, sur la vente et sur l\'ardoise que s\'ils sont acceptés', function (): void {
        app(SaveAcceptedMethod::class)->handle($this->branch->id, PaymentMethod::Cash, false);
        app(SaveAcceptedMethod::class)->handle($this->branch->id, PaymentMethod::Card, false);

        Livewire::actingAs($this->reception)->test(SaleDesk::class)
            ->assertSet('payments.0.method', 'mobile_money')
            ->call('pickMethod', 'card')
            ->assertSet('payments.0.method', 'mobile_money')
            ->call('pickMethod', 'transfer')
            ->assertSet('payments.0.method', 'transfer')
            ->call('addPayment')
            ->assertSet('payments.1.method', 'mobile_money');

        app(UpdateSetting::class)->handle('sales.allow_credit', true, SettingScope::Branch, $this->branch->id);
        $sale = app(RecordSale::class)->handle(new NewSale($this->fafa->id, $this->branch->id, [], [], products: [new SaleProductInput($this->water->public_id, 1)]), $this->reception->id);
        Livewire::actingAs($this->reception)->test(SaleShow::class, ['sale' => $sale->public_id])
            ->assertSet('method', 'mobile_money')
            ->assertDontSeeHtml('<option value="card">');

        app(PutOnTab::class)->handle(new NewSale($this->fafa->id, $this->branch->id, [], [], products: [new SaleProductInput($this->water->public_id, 1)]), $this->reception->id);
        $tab = app(Tabs::class)->open($this->fafa->id, $this->branch->id);
        Livewire::actingAs($this->reception)->test(TabBoard::class)
            ->call('select', $tab?->public_id)
            ->call('toPay')
            ->assertSet('method', 'mobile_money')
            ->assertDontSeeHtml("pickMethod('cash')");
    });
});

describe('l\'écran Réglages › Caisse', function (): void {
    it('montre une ligne par salle et coupe un moyen d\'un geste', function (): void {
        Livewire::actingAs($this->director)->test(SalesSettings::class)
            ->assertSee('Moyens de paiement acceptés')
            ->assertSee('Club Démo Fidjrossè')
            ->assertSeeHtml('aria-label="Carte à Club Démo Calavi"')
            ->call('switchMethod', $this->branch->id, 'card')
            ->assertSet('notice', 'Enregistré')
            ->call('switchMethod', $this->branch->id, 'cash')
            ->call('switchMethod', $this->branch->id, 'transfer')
            ->call('switchMethod', $this->branch->id, 'mobile_money')
            ->assertSet('errorField', 'method')
            ->assertSee('Gardez au moins un moyen de paiement dans la salle.');

        expect(acceptedHere($this->branch->id))->toBe(['mobile_money'])
            ->and(acceptedHere($this->other->id))->toHaveCount(4);
    });
});
