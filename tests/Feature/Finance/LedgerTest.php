<?php

declare(strict_types=1);

use App\Modules\Finance\Actions\ArchiveAccount;
use App\Modules\Finance\Actions\CreateStarterAccounts;
use App\Modules\Finance\Actions\PostOnlinePayment;
use App\Modules\Finance\Actions\PostSalePayment;
use App\Modules\Finance\Actions\RestoreAccount;
use App\Modules\Finance\Actions\SaveAccount;
use App\Modules\Finance\Actions\SetOpeningBalance;
use App\Modules\Finance\Actions\SetPaymentRoute;
use App\Modules\Finance\Actions\SortEntry;
use App\Modules\Finance\Data\AccountInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\AccountProvider;
use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Enums\RoutedMethod;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\PaymentRoute;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Finance\Queries\PaymentRoutes;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Inventory\Actions\ReceiveStock;
use App\Modules\Inventory\Actions\SaveProduct;
use App\Modules\Inventory\Data\ProductInput;
use App\Modules\Inventory\Data\ReceiptInput;
use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Payments\Events\PaymentSucceeded;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSaleLines;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\RefundRequest;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Events\SalePaymentTaken;
use App\Modules\Sales\Models\Sale;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-16 08:30:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->cal));
    $this->water = app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '300', 2));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->cal, $this->water->public_id, 40, '150'));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->fid, $this->water->public_id, 40, '150'));
    openDrawer($this->manager->id, $this->cal);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function account(AccountKind $kind, ?int $branch, ?AccountProvider $provider = null, string $detail = '', string $opening = '', string $name = ''): Account
{
    return app(SaveAccount::class)->handle(new AccountInput($kind, $name, $branch, $provider, $detail, opening: $opening));
}

/**
 * Vend des bouteilles d'eau (300 F pièce) payées par un moyen donné.
 */
function sellWater(object $test, int $branch, PaymentMethod $method, int $quantity = 1): Sale
{
    return app(RecordSale::class)->handle(new NewSale(null, $branch, [], [new PaymentInput($method, 300 * $quantity)],
        products: [new SaleProductInput($test->water->public_id, $quantity)]), $test->manager->id);
}

function balanceOf(Account $account): int
{
    return app(Balances::class)->of($account->id);
}

describe('les comptes', function (): void {
    it('crée les comptes de départ et dirige les paiements de la caisse dessus, une seule fois', function (): void {
        $made = app(CreateStarterAccounts::class)->handle($this->owner->id);

        expect($made)->toHaveCount(7)
            ->and(collect($made)->map->title()->all())->toBe(['Coffre', 'MTN MoMo', 'Coffre', 'MTN MoMo', 'Banque', 'KkiaPay', 'FedaPay'])
            ->and(app(PaymentRoutes::class)->find($this->cal, RoutedMethod::MobileMoney)?->id)->toBe($made[1]->id)
            ->and(app(PaymentRoutes::class)->find($this->fid, RoutedMethod::MobileMoney)?->id)->toBe($made[3]->id)
            ->and(app(PaymentRoutes::class)->find($this->fid, RoutedMethod::Card)?->id)->toBe($made[4]->id)
            ->and(app(PaymentRoutes::class)->find($this->cal, RoutedMethod::Online, AccountProvider::FedaPay)?->id)->toBe($made[6]->id)
            ->and($made[5]->managers_see)->toBeFalse();

        expect(fn () => app(CreateStarterAccounts::class)->handle())->toThrow(FinanceRefused::class, 'Des comptes existent déjà.');
    });

    it('pose le solde de départ, puis le corrige en ajoutant la différence avec une trace', function (): void {
        $momo = account(AccountKind::MobileMoney, $this->cal, AccountProvider::Mtn, '97 00 00 01', '120 000');

        expect($momo->title())->toBe('MTN MoMo · 97 00 00 01')
            ->and(balanceOf($momo))->toBe(120000);

        $fix = app(SetOpeningBalance::class)->handle($momo->public_id, '125000', $this->owner->id);
        expect($fix?->amount_minor)->toBe(5000)
            ->and($fix?->note)->toContain('Solde de départ corrigé')
            ->and(balanceOf($momo))->toBe(125000)
            ->and(LedgerEntry::query()->where('account_id', $momo->id)->count())->toBe(2)
            // Rien à changer : rien n'est ajouté. Un découvert est accepté.
            ->and(app(SetOpeningBalance::class)->handle($momo->public_id, '125 000'))->toBeNull()
            ->and(app(SetOpeningBalance::class)->handle($momo->public_id, '-15000')?->amount_minor)->toBe(-140000)
            ->and(balanceOf($momo))->toBe(-15000);

        expect(fn () => app(SetOpeningBalance::class)->handle($momo->public_id, 'beaucoup'))->toThrow(FinanceRefused::class, 'Montant illisible');
    });

    it('refuse un doublon, un opérateur qui ne va pas avec le type, et un changement de salle après des opérations', function (): void {
        $momo = account(AccountKind::MobileMoney, $this->cal, AccountProvider::Mtn, '97 00 00 01', '1000');

        expect(fn () => account(AccountKind::MobileMoney, $this->cal, AccountProvider::Mtn, '97 00 00 01'))->toThrow(FinanceRefused::class, 'Un compte identique existe déjà')
            ->and(fn () => account(AccountKind::Bank, null, AccountProvider::Mtn))->toThrow(FinanceRefused::class, 'opérateur')
            ->and(fn () => app(SaveAccount::class)->handle(new AccountInput(AccountKind::MobileMoney, '', $this->fid, AccountProvider::Mtn, '97 00 00 01'), $momo->public_id))
            ->toThrow(FinanceRefused::class, 'ne change plus de salle');

        // Le même numéro dans l'autre salle, et un renommage, passent.
        account(AccountKind::MobileMoney, $this->fid, AccountProvider::Mtn, '97 00 00 01');
        $renamed = app(SaveAccount::class)->handle(new AccountInput(AccountKind::MobileMoney, 'MoMo accueil', $this->cal, AccountProvider::Mtn, '97 00 00 01'), $momo->public_id);
        expect($renamed->title())->toBe('MoMo accueil · 97 00 00 01');
    });

    it('archive un compte : il ne reçoit plus de paiements, son historique reste, et il se remet en service', function (): void {
        $momo = account(AccountKind::MobileMoney, $this->cal, AccountProvider::Mtn, '97 00 00 01', '5000');
        app(SetPaymentRoute::class)->handle($this->cal, RoutedMethod::MobileMoney, $momo->public_id);

        app(ArchiveAccount::class)->handle($momo->public_id);
        expect(PaymentRoute::query()->count())->toBe(0)
            ->and(app(PaymentRoutes::class)->find($this->cal, RoutedMethod::MobileMoney))->toBeNull()
            ->and(balanceOf($momo))->toBe(5000);

        app(RestoreAccount::class)->handle($momo->public_id);
        expect(app(PaymentRoutes::class)->find($this->cal, RoutedMethod::MobileMoney)?->id)->toBe($momo->id);
    });

    it('garde le registre en ajout seul', function (): void {
        $safe = account(AccountKind::Safe, $this->cal, opening: '350000', name: 'Coffre');
        $entry = LedgerEntry::query()->where('account_id', $safe->id)->sole();

        expect(fn () => $entry->update(['amount_minor' => 1]))->toThrow(LogicException::class)
            ->and(fn () => $entry->delete())->toThrow(LogicException::class);
    });
});

describe('où arrivent les paiements', function (): void {
    beforeEach(function (): void {
        $this->momoCal = account(AccountKind::MobileMoney, $this->cal, AccountProvider::Mtn, '97 00 00 01');
        $this->momoFid = account(AccountKind::MobileMoney, $this->fid, AccountProvider::Mtn, '97 00 00 03');
        $this->bank = account(AccountKind::Bank, null, name: 'Banque');
    });

    it('range Mobile Money sur le numéro de la salle, carte et virement à la banque, et laisse les espèces au tiroir', function (): void {
        sellWater($this, $this->cal, PaymentMethod::MobileMoney, 2);
        sellWater($this, $this->fid, PaymentMethod::MobileMoney);
        sellWater($this, $this->cal, PaymentMethod::Card, 3);
        sellWater($this, $this->cal, PaymentMethod::Cash, 4);

        expect(balanceOf($this->momoCal))->toBe(600)
            ->and(balanceOf($this->momoFid))->toBe(300)
            ->and(balanceOf($this->bank))->toBe(900)
            ->and(LedgerEntry::query()->count())->toBe(3);

        $entry = LedgerEntry::query()->where('account_id', $this->momoCal->id)->sole();
        expect($entry->kind)->toBe(EntryKind::Sale)
            ->and($entry->label)->toBe('CAL-000001')
            ->and($entry->branch_id)->toBe($this->cal)
            ->and($entry->occurred_at->toDateTimeString())->toBe('2026-12-16 08:30:00')
            ->and($entry->created_by)->toBe($this->manager->id);
    });

    it('suit le choix de la salle avant celui de toutes les salles', function (): void {
        $momo2 = account(AccountKind::MobileMoney, $this->cal, AccountProvider::Moov, '95 00 00 02');
        // Deux numéros à Calavi, rien de choisi : la vente attend dans « À ranger ».
        sellWater($this, $this->cal, PaymentMethod::MobileMoney);
        $unsorted = Account::query()->where('unsorted', true)->where('branch_id', $this->cal)->sole();
        expect(balanceOf($unsorted))->toBe(300);

        app(SetPaymentRoute::class)->handle(null, RoutedMethod::MobileMoney, $this->bank->public_id);
        app(SetPaymentRoute::class)->handle($this->cal, RoutedMethod::MobileMoney, $momo2->public_id);
        sellWater($this, $this->cal, PaymentMethod::MobileMoney);
        sellWater($this, $this->fid, PaymentMethod::MobileMoney);
        expect(balanceOf($momo2))->toBe(300)
            ->and(balanceOf($this->bank))->toBe(300);

        // Revenir au choix de toutes les salles.
        app(SetPaymentRoute::class)->handle($this->cal, RoutedMethod::MobileMoney, null);
        expect(app(PaymentRoutes::class)->find($this->cal, RoutedMethod::MobileMoney)?->id)->toBe($this->bank->id);

        expect(fn () => app(SetPaymentRoute::class)->handle($this->cal, RoutedMethod::MobileMoney, $this->momoFid->public_id))
            ->toThrow(FinanceRefused::class, 'appartient à une autre salle')
            ->and(fn () => app(SetPaymentRoute::class)->handle(null, RoutedMethod::Card, $this->momoCal->public_id))
            ->toThrow(FinanceRefused::class, 'appartient à une autre salle');
    });

    it('fait sortir un remboursement du même compte, et un règlement ajouté plus tard y entre aussi', function (): void {
        $sale = sellWater($this, $this->cal, PaymentMethod::MobileMoney, 3);
        $line = $sale->lines->sole();
        app(RefundSaleLines::class)->handle($sale, new RefundRequest([$line->id => 1], RefundReason::Unhappy, method: PaymentMethod::MobileMoney), $this->manager->id);

        $refund = LedgerEntry::query()->where('kind', EntryKind::Refund)->sole();
        expect($refund->amount_minor)->toBe(-300)
            ->and($refund->account_id)->toBe($this->momoCal->id)
            ->and($refund->note)->toBe('Rendu en Mobile Money')
            ->and(balanceOf($this->momoCal))->toBe(600);
    });

    it('ne compte jamais deux fois le même encaissement', function (): void {
        sellWater($this, $this->cal, PaymentMethod::MobileMoney);
        $payment = Sale::query()->sole()->payments->sole();
        $event = new SalePaymentTaken($payment->id, $payment->sale_id, $this->cal, PaymentMethod::MobileMoney, 300, 'XOF', 'CAL-000001', false, false, CarbonImmutable::now(), null);

        expect(app(PostSalePayment::class)->handle($event))->toBeNull()
            ->and(balanceOf($this->momoCal))->toBe(300);
    });

    it('range un paiement en ligne sur le compte du service qui l\'a reçu', function (): void {
        $kkia = account(AccountKind::Online, null, AccountProvider::KkiaPay);
        $feda = account(AccountKind::Online, null, AccountProvider::FedaPay);
        $paid = fn (int $id, string $provider): PaymentSucceeded => new PaymentSucceeded($id, 'pay-'.$id, $this->fid, 'renewal', null, 17500, 'XOF', $provider, 'Mensuel musculation', 'Koffi Démo');

        app(PostOnlinePayment::class)->handle($paid(1, 'kkiapay'));
        app(PostOnlinePayment::class)->handle($paid(1, 'kkiapay'));
        app(PostOnlinePayment::class)->handle($paid(2, 'fedapay'));
        event($paid(3, 'fedapay'));

        $entry = LedgerEntry::query()->where('account_id', $kkia->id)->sole();
        expect($entry->kind)->toBe(EntryKind::Online)
            ->and($entry->label)->toBe('Mensuel musculation · Koffi Démo')
            ->and($entry->branch_id)->toBe($this->fid)
            ->and(balanceOf($feda))->toBe(35000);
    });

    it('range ce qui attend dans « À ranger » sur son compte, une seule fois, à la date d\'origine', function (): void {
        account(AccountKind::MobileMoney, $this->cal, AccountProvider::Moov, '95 00 00 02');
        sellWater($this, $this->cal, PaymentMethod::MobileMoney, 2);
        $waiting = LedgerEntry::query()->sole();
        CarbonImmutable::setTestNow('2026-12-17 10:00:00');

        $moved = app(SortEntry::class)->handle($waiting->id, $this->momoCal->public_id, $this->owner->id);

        expect($moved->account_id)->toBe($this->momoCal->id)
            ->and($moved->kind)->toBe(EntryKind::Sale)
            ->and($moved->occurred_at->toDateTimeString())->toBe('2026-12-16 08:30:00')
            ->and(balanceOf($this->momoCal))->toBe(600)
            ->and(balanceOf($waiting->account))->toBe(0)
            ->and(LedgerEntry::query()->count())->toBe(3);

        expect(fn () => app(SortEntry::class)->handle($waiting->id, $this->momoCal->public_id))->toThrow(FinanceRefused::class, 'déjà rangée')
            ->and(fn () => app(SortEntry::class)->handle($moved->id, $this->momoCal->public_id))->toThrow(FinanceRefused::class, 'pas dans « À ranger »');
    });
});
