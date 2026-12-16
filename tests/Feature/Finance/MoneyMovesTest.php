<?php

declare(strict_types=1);

use App\Modules\Finance\Actions\CancelTransfer;
use App\Modules\Finance\Actions\ConfirmTransfer;
use App\Modules\Finance\Actions\CountSafe;
use App\Modules\Finance\Actions\PostCashHandover;
use App\Modules\Finance\Actions\RemindHeldCash;
use App\Modules\Finance\Actions\SaveAccount;
use App\Modules\Finance\Actions\SaveFinanceRule;
use App\Modules\Finance\Actions\TransferMoney;
use App\Modules\Finance\Data\AccountInput;
use App\Modules\Finance\Data\TransferInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\AccountProvider;
use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Events\CashHeldLong;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Livewire\FinanceSettings;
use App\Modules\Finance\Livewire\TreasuryPage;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\SafeCount;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Finance\Queries\FinanceRules;
use App\Modules\Finance\Queries\HeldCash;
use App\Modules\Finance\Queries\Transfers;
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
use App\Modules\Sales\Actions\CloseCashSession;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Data\CashCount;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Events\CashHandedOver;
use App\Modules\Sales\Models\CashClosing;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-16 08:30:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->cal));
    $this->other = app(InviteStaff::class)->handle(new NewStaff('Gérant Fidjrossè', 'gerant2@example.test', Role::Manager, $this->fid));
    $this->desk = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->cal));
    $this->water = app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '300', 2));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->cal, $this->water->public_id, 400, '150'));
    $this->safe = app(SaveAccount::class)->handle(new AccountInput(AccountKind::Safe, 'Coffre', $this->cal, null, '', opening: '100 000'));
    $this->momo = app(SaveAccount::class)->handle(new AccountInput(AccountKind::MobileMoney, '', $this->cal, AccountProvider::Mtn, '97 00 00 01'));
    $this->bank = app(SaveAccount::class)->handle(new AccountInput(AccountKind::Bank, 'Banque', null, null, '', managersSee: true));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

/** L'accueil vend des bouteilles en espèces puis ferme sa caisse et remet tout au gérant. */
function handOver(object $test, int $bottles, ?int $to = null): CashClosing
{
    $session = openDrawer($test->desk->id, $test->cal);
    app(RecordSale::class)->handle(new NewSale(null, $test->cal, [], [new PaymentInput(PaymentMethod::Cash, 300 * $bottles)],
        products: [new SaleProductInput($test->water->public_id, $bottles)]), $test->desk->id);

    return app(CloseCashSession::class)->handle($session, new CashCount(300 * $bottles, null, 0, $to ?? $test->manager->id), $test->desk->id);
}

function solde(Account $account): int
{
    return app(Balances::class)->of($account->id);
}

function handOf(object $test): Account
{
    return Account::query()->where('kind', AccountKind::Hand)->where('holder_id', $test->manager->id)->firstOrFail();
}

describe('l\'argent en main', function (): void {
    it('passe en main du gérant à la fermeture, une seule fois, avec le nom de la caisse', function (): void {
        $closing = handOver($this, 10);

        $hand = handOf($this);
        expect($hand->branch_id)->toBe($this->cal)
            ->and($hand->title())->toBe('En main de Rachid Démo')
            ->and(solde($hand))->toBe(3000);
        $entry = LedgerEntry::query()->where('account_id', $hand->id)->sole();
        expect($entry->kind)->toBe(EntryKind::Handover)
            ->and($entry->label)->toBe('Fermeture de caisse de Aïcha Démo');

        // Le même événement rejoué ne double rien.
        app(PostCashHandover::class)->handle(new CashHandedOver($closing->id, $this->cal, $this->manager->id, 3000, 'XOF', 'Aïcha Démo', CarbonImmutable::now(), $this->desk->id));
        expect(solde($hand))->toBe(3000);
    });

    it('va directement au coffre si la salle le règle et n\'a qu\'un coffre', function (): void {
        app(SaveFinanceRule::class)->handle($this->cal, 'to_safe', true, $this->owner->id);
        handOver($this, 10);

        expect(solde($this->safe))->toBe(103000)
            ->and(Account::query()->where('kind', AccountKind::Hand)->exists())->toBeFalse();
    });

    it('reste en main quand la salle a deux coffres, même réglée « au coffre »', function (): void {
        app(SaveAccount::class)->handle(new AccountInput(AccountKind::Safe, 'Coffre du bureau', $this->cal, null, ''));
        app(SaveFinanceRule::class)->handle(null, 'to_safe', true, $this->owner->id);
        handOver($this, 10);

        expect(solde(handOf($this)))->toBe(3000)->and(solde($this->safe))->toBe(100000);
    });

    it('ne crée rien quand rien n\'est remis', function (): void {
        $session = openDrawer($this->desk->id, $this->cal);
        app(CloseCashSession::class)->handle($session, new CashCount(0, null, 0), $this->desk->id);

        expect(Account::query()->where('kind', AccountKind::Hand)->exists())->toBeFalse();
    });

    it('se dépose en partie : le plus ancien part en premier', function (): void {
        handOver($this, 10);
        CarbonImmutable::setTestNow('2026-12-17 20:00:00');
        handOver($this, 5);
        $hand = handOf($this);

        app(TransferMoney::class)->handle(new TransferInput($hand->public_id, $this->safe->public_id, '2 000', by: $this->manager->id));

        $batches = app(HeldCash::class)->batches($hand);
        expect(solde($hand))->toBe(2500)
            ->and(solde($this->safe))->toBe(102000)
            ->and(array_map(fn (array $b): int => $b['left'], $batches))->toBe([1000, 1500])
            ->and(app(HeldCash::class)->since($hand)?->toDateString())->toBe('2026-12-16');
    });

    it('ne se dépose que par la personne qui le garde, ou la direction', function (): void {
        handOver($this, 10);
        $hand = handOf($this);

        expect(fn () => app(TransferMoney::class)->handle(new TransferInput($hand->public_id, $this->safe->public_id, '1 000', by: $this->desk->id)))
            ->toThrow(FinanceRefused::class, 'Seule la personne qui garde cet argent');

        app(TransferMoney::class)->handle(new TransferInput($hand->public_id, $this->safe->public_id, '1 000', by: $this->owner->id, direction: true));
        expect(solde($hand))->toBe(2000);
    });
});

describe('les virements', function (): void {
    it('passe d\'un compte à l\'autre, frais à part, et refuse ce qui n\'a pas de sens', function (): void {
        $t = app(TransferMoney::class)->handle(new TransferInput($this->safe->public_id, $this->momo->public_id, '50 000', '500', note: ' dépôt  agent ', by: $this->manager->id));

        expect(solde($this->safe))->toBe(49500)
            ->and(solde($this->momo))->toBe(50000)
            ->and($t->note)->toBe('dépôt agent')
            ->and(LedgerEntry::query()->where('kind', EntryKind::Fee)->sole()->amount_minor)->toBe(-500)
            ->and(app(Transfers::class)->arrived($t))->toBeTrue();

        $bad = fn (TransferInput $in) => fn () => app(TransferMoney::class)->handle($in);
        expect($bad(new TransferInput($this->safe->public_id, $this->safe->public_id, '1')))->toThrow(FinanceRefused::class)
            ->and($bad(new TransferInput($this->safe->public_id, $this->momo->public_id, '0')))->toThrow(FinanceRefused::class, 'Indiquez un montant')
            ->and($bad(new TransferInput($this->safe->public_id, $this->momo->public_id, 'abc')))->toThrow(FinanceRefused::class);
    });

    it('laisse passer un solde négatif : c\'est signalé, pas bloqué', function (): void {
        app(TransferMoney::class)->handle(new TransferInput($this->safe->public_id, $this->bank->public_id, '150 000', by: $this->owner->id));

        expect(solde($this->safe))->toBe(-50000);
    });

    it('reste en route jusqu\'à ce qu\'on le marque arrivé', function (): void {
        $t = app(TransferMoney::class)->handle(new TransferInput($this->safe->public_id, $this->bank->public_id, '80 000', inTransit: true, by: $this->manager->id));

        expect(solde($this->safe))->toBe(20000)
            ->and(solde($this->bank))->toBe(0)
            ->and(app(Transfers::class)->inTransit([$this->bank->id])->modelKeys())->toBe([$t->id]);

        app(ConfirmTransfer::class)->handle($t->public_id, $this->manager->id);

        expect(solde($this->bank))->toBe(80000)
            ->and(app(Transfers::class)->inTransit([$this->bank->id]))->toBeEmpty();
        expect(fn () => app(ConfirmTransfer::class)->handle($t->public_id, $this->manager->id))->toThrow(FinanceRefused::class, 'déjà arrivé');
    });

    it('s\'annule dans les 15 minutes par son auteur, puis plus', function (): void {
        $t = app(TransferMoney::class)->handle(new TransferInput($this->safe->public_id, $this->momo->public_id, '10 000', '100', by: $this->manager->id));

        expect(fn () => app(CancelTransfer::class)->handle($t->public_id, $this->other->id))->toThrow(FinanceRefused::class, 'Seule la personne qui l\'a fait');

        app(CancelTransfer::class)->handle($t->public_id, $this->manager->id);
        expect(solde($this->safe))->toBe(100000)
            ->and(solde($this->momo))->toBe(0)
            ->and(LedgerEntry::query()->where('kind', EntryKind::Reversal)->count())->toBe(3);
        expect(fn () => app(CancelTransfer::class)->handle($t->public_id, $this->manager->id))->toThrow(FinanceRefused::class);

        $late = app(TransferMoney::class)->handle(new TransferInput($this->safe->public_id, $this->momo->public_id, '10 000', by: $this->manager->id));
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(16));
        expect(fn () => app(CancelTransfer::class)->handle($late->public_id, $this->manager->id))->toThrow(FinanceRefused::class, '15 minutes');
    });

    it('annulé en route, il ne s\'affiche plus en route', function (): void {
        $t = app(TransferMoney::class)->handle(new TransferInput($this->safe->public_id, $this->bank->public_id, '5 000', inTransit: true, by: $this->manager->id));
        app(CancelTransfer::class)->handle($t->public_id, $this->manager->id);

        expect(app(Transfers::class)->inTransit([$this->safe->id, $this->bank->id]))->toBeEmpty()
            ->and(solde($this->safe))->toBe(100000);
        expect(fn () => app(ConfirmTransfer::class)->handle($t->public_id, $this->manager->id))->toThrow(FinanceRefused::class, 'annulé');
    });
});

describe('le comptage du coffre', function (): void {
    it('inscrit l\'écart au journal et garde le comptage', function (): void {
        $count = app(CountSafe::class)->handle($this->safe->public_id, '97 500', 'pièce tombée', $this->manager->id);

        expect($count->expected_minor)->toBe(100000)
            ->and($count->counted_minor)->toBe(97500)
            ->and(solde($this->safe))->toBe(97500);
        $entry = LedgerEntry::query()->where('kind', EntryKind::Count)->sole();
        expect($entry->amount_minor)->toBe(-2500)->and($entry->note)->toBe('pièce tombée');
    });

    it('n\'écrit rien quand le compte est juste, et ne compte que les coffres', function (): void {
        app(CountSafe::class)->handle($this->safe->public_id, '100000', '', $this->manager->id);

        expect(SafeCount::query()->count())->toBe(1)
            ->and(LedgerEntry::query()->where('kind', EntryKind::Count)->exists())->toBeFalse();
        expect(fn () => app(CountSafe::class)->handle($this->momo->public_id, '1', '', $this->manager->id))->toThrow(FinanceRefused::class, 'Seul un coffre');
        expect(fn () => app(CountSafe::class)->handle($this->safe->public_id, '', '', $this->manager->id))->toThrow(FinanceRefused::class);
    });
});

describe('le rappel de l\'argent gardé', function (): void {
    it('prévient après le délai de la salle, une fois par jour', function (): void {
        Event::fake([CashHeldLong::class]);
        handOver($this, 10);

        CarbonImmutable::setTestNow('2026-12-17 09:00:00');
        expect(app(RemindHeldCash::class)->handle())->toBe(0);

        CarbonImmutable::setTestNow('2026-12-18 09:00:00');
        expect(app(RemindHeldCash::class)->handle())->toBe(1)
            ->and(app(RemindHeldCash::class)->handle())->toBe(0);
        Event::assertDispatched(CashHeldLong::class, fn (CashHeldLong $e): bool => $e->holderId === $this->manager->id && $e->amountMinor === 3000 && $e->days === 2);

        CarbonImmutable::setTestNow('2026-12-19 09:00:00');
        expect(app(RemindHeldCash::class)->handle())->toBe(1);
    });

    it('se coupe à 0 jour et se tait quand tout est déposé', function (): void {
        Event::fake([CashHeldLong::class]);
        handOver($this, 10);
        app(SaveFinanceRule::class)->handle($this->cal, 'held', 0, $this->owner->id);
        CarbonImmutable::setTestNow('2026-12-20 09:00:00');
        expect(app(RemindHeldCash::class)->handle())->toBe(0);

        app(SaveFinanceRule::class)->handle($this->cal, 'held', null, $this->owner->id);
        app(TransferMoney::class)->handle(new TransferInput(handOf($this)->public_id, $this->safe->public_id, '3 000', by: $this->manager->id));
        expect(app(RemindHeldCash::class)->handle())->toBe(0);
        Event::assertNotDispatched(CashHeldLong::class);
    });
});

describe('les règles', function (): void {
    it('se règlent pour toutes les salles puis salle par salle, et refusent les valeurs non prévues', function (): void {
        $rules = app(FinanceRules::class);
        expect($rules->effective($this->cal))->toBe(['to_safe' => false, 'held' => 2, 'receipt' => 10000, 'bill' => 3, 'budget' => 80]);

        app(SaveFinanceRule::class)->handle(null, 'held', 3, $this->owner->id);
        app(SaveFinanceRule::class)->handle($this->fid, 'held', 7, $this->owner->id);
        expect($rules->heldDays($this->cal))->toBe(3)
            ->and($rules->heldDays($this->fid))->toBe(7)
            ->and($rules->own($this->cal))->toBe(['to_safe' => null, 'held' => null, 'receipt' => null, 'bill' => null, 'budget' => null]);

        expect(fn () => app(SaveFinanceRule::class)->handle(null, 'held', 5, $this->owner->id))->toThrow(FinanceRefused::class);
    });
});

describe('les écrans', function (): void {
    it('le gérant dépose son argent en main depuis la Trésorerie', function (): void {
        handOver($this, 10);
        $hand = handOf($this);
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);

        Livewire::test(TreasuryPage::class, ['account' => $hand->public_id])
            ->assertSee('En main de Rachid Démo')
            ->assertSee('Reçu des fermetures de caisse')
            ->call('openMove')
            ->assertSee('Coffre')
            ->assertSee('Banque')
            ->set('moveTo', $this->safe->public_id)
            ->set('moveAmount', '5 000')
            ->assertSee('plus que ce que vous avez en main')
            ->call('quickAmount', 3000, 'XOF')
            ->assertSet('moveAmount', '3000')
            ->call('move')
            ->assertHasNoErrors()
            ->assertSet('panel', '');

        expect(solde($hand))->toBe(0)->and(solde($this->safe))->toBe(103000);
    });

    it('le gérant compte le coffre, voit l\'écart, et marque un virement arrivé', function (): void {
        $t = app(TransferMoney::class)->handle(new TransferInput($this->safe->public_id, $this->bank->public_id, '20 000', inTransit: true, by: $this->manager->id));
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);

        Livewire::test(TreasuryPage::class, ['account' => $this->safe->public_id])
            ->assertSee('En route')
            ->assertSee('Jamais compté dans NOGYM.')
            ->call('openCount')
            ->set('countAmount', '79 000')
            ->assertSee('Il manque cet argent.')
            ->call('count')
            ->assertSet('panel', '')
            ->call('arrived', $t->public_id)
            ->assertDontSee('Annuler (15 min)');

        expect(solde($this->safe))->toBe(79000)->and(solde($this->bank))->toBe(20000);
    });

    it('l\'accueil ne voit pas la Trésorerie, le gérant ne touche pas l\'en main d\'un autre', function (): void {
        handOver($this, 10, $this->owner->id);
        $hand = Account::query()->where('kind', AccountKind::Hand)->sole();
        $this->actingAs($this->desk);
        Livewire::test(TreasuryPage::class)->assertForbidden();

        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);
        Livewire::test(TreasuryPage::class, ['account' => $hand->public_id])
            ->assertSee('En main de Propriétaire Démo')
            ->assertDontSee('Déposer');
    });

    it('la direction règle les règles par salle', function (): void {
        $this->actingAs($this->owner);

        Livewire::test(FinanceSettings::class)
            ->assertSee('Catégories')
            ->call('setRule', (string) $this->cal, 'to_safe', 'safe')
            ->call('setRule', 'all', 'held', '1')
            ->assertSee('Règle enregistrée.');

        expect(app(FinanceRules::class)->cashToSafe($this->cal))->toBeTrue()
            ->and(app(FinanceRules::class)->cashToSafe($this->fid))->toBeFalse()
            ->and(app(FinanceRules::class)->heldDays($this->fid))->toBe(1);
    });
});
