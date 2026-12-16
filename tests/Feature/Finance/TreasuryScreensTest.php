<?php

declare(strict_types=1);

use App\Modules\Finance\Actions\SaveAccount;
use App\Modules\Finance\Actions\SetOpeningBalance;
use App\Modules\Finance\Data\AccountInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\AccountProvider;
use App\Modules\Finance\Enums\RoutedMethod;
use App\Modules\Finance\Livewire\FinanceSettings;
use App\Modules\Finance\Livewire\TreasuryPage;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\LedgerEntry;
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
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-16 08:30:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->cal));
    $this->desk = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->cal));
    $save = app(SaveAccount::class);
    $this->safeCal = $save->handle(new AccountInput(AccountKind::Safe, 'Coffre', $this->cal, opening: '412000'));
    $this->momoCal = $save->handle(new AccountInput(AccountKind::MobileMoney, '', $this->cal, AccountProvider::Mtn, '97 00 00 01', opening: '120000'));
    $this->safeFid = $save->handle(new AccountInput(AccountKind::Safe, 'Coffre', $this->fid, opening: '198500'));
    $this->bank = $save->handle(new AccountInput(AccountKind::Bank, 'Banque', null, opening: '2845600'));
    $this->kkia = $save->handle(new AccountInput(AccountKind::Online, '', null, AccountProvider::KkiaPay, managersSee: false, opening: '96400'));
    $water = app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '300', 2));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->cal, $water->public_id, 40, '150'));
    $this->water = $water;
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

describe('l\'écran Trésorerie', function (): void {
    it('montre au gérant les comptes de sa salle et les communs ouverts aux gérants, jamais ceux d\'une autre salle', function (): void {
        app(BranchContext::class)->set($this->cal);
        Livewire::actingAs($this->manager)->test(TreasuryPage::class)
            ->assertSeeHtmlInOrder(['Trésorerie', 'Club Démo Calavi', 'Coffre', 'MTN MoMo · 97 00 00 01', 'Commun', 'Banque'])
            ->assertSee("3\u{202F}377\u{202F}600")
            ->assertDontSee('KkiaPay')
            ->assertDontSee("198\u{202F}500")
            ->assertDontSee('Gérer les comptes')
            // Un compte d'une autre salle demandé par l'adresse : on retombe sur le premier compte visible.
            ->set('account', $this->safeFid->public_id)
            ->assertDontSee("198\u{202F}500");

        expect(Account::query()->visibleIn($this->cal, false)->pluck('id')->all())
            ->toBe([$this->safeCal->id, $this->momoCal->id, $this->bank->id]);
    });

    it('montre à la direction tous les comptes, le journal et le solde après chaque ligne', function (): void {
        app(RecordSale::class)->handle(new NewSale(null, $this->cal, [], [new PaymentInput(PaymentMethod::MobileMoney, 600)],
            products: [new SaleProductInput($this->water->public_id, 2)]), $this->manager->id);

        Livewire::actingAs($this->owner)->test(TreasuryPage::class)
            ->assertSeeHtmlInOrder(['Club Démo Calavi', 'Club Démo Fidjrossè', 'Commun', 'KkiaPay'])
            ->assertSee("3\u{202F}673\u{202F}100")
            ->call('pickAccount', $this->momoCal->public_id)
            ->assertSeeHtmlInOrder(['MTN MoMo · 97 00 00 01', "120\u{202F}600", 'Journal', '2 opérations', 'Vente', 'CAL-000001', 'Mobile Money', '+600', "120\u{202F}600", 'Solde de départ', "+120\u{202F}000", "120\u{202F}000"]);
    });

    it('laisse la direction ranger ce qui attend, avec le choix limité à la salle et aux comptes communs', function (): void {
        app(SaveAccount::class)->handle(new AccountInput(AccountKind::MobileMoney, '', $this->cal, AccountProvider::Moov, '95 00 00 02'));
        app(RecordSale::class)->handle(new NewSale(null, $this->cal, [], [new PaymentInput(PaymentMethod::MobileMoney, 300)],
            products: [new SaleProductInput($this->water->public_id, 1)]), $this->manager->id);
        $unsorted = Account::query()->where('unsorted', true)->sole();
        $entry = LedgerEntry::query()->where('account_id', $unsorted->id)->sole();

        Livewire::actingAs($this->owner)->test(TreasuryPage::class, ['account' => $unsorted->public_id])
            ->assertSee('À ranger')
            ->call('startSort', $entry->id)
            ->assertSee('Moov Money · 95 00 00 02')
            ->assertDontSee('Club Démo Fidjrossè · Coffre')
            ->call('sort')
            ->assertSee('Choisissez le compte.')
            ->set('sortTarget', $this->momoCal->public_id)
            ->call('sort')
            ->assertSee('Rangé sur MTN MoMo · 97 00 00 01.');

        expect(LedgerEntry::query()->where('account_id', $this->momoCal->id)->sum('amount_minor'))->toEqual(120300);
    });

    it('signale un solde négatif sans rien bloquer', function (): void {
        app(SetOpeningBalance::class)->handle($this->safeCal->public_id, '-5000');

        Livewire::actingAs($this->owner)->test(TreasuryPage::class, ['account' => $this->safeCal->public_id])
            ->assertSee('Ce solde est négatif');
    });

    it('refuse l\'écran à l\'accueil et le rangement au gérant', function (): void {
        app(BranchContext::class)->set($this->cal);
        Livewire::actingAs($this->desk)->test(TreasuryPage::class)->assertForbidden();
        Livewire::actingAs($this->manager)->test(TreasuryPage::class)->call('startSort', 1)->assertForbidden();
    });
});

describe('Réglages › Trésorerie', function (): void {
    it('crée un compte depuis le tiroir, avec son solde de départ', function (): void {
        Livewire::actingAs($this->owner)->test(FinanceSettings::class)
            ->assertSeeHtmlInOrder(['Réglages › Trésorerie', 'Comptes', 'Coffre', 'Club Démo Calavi', 'Direction, gérant de la salle', 'KkiaPay', 'Direction seule'])
            ->call('newAccount')
            ->assertSee('Nouveau compte')
            ->call('pickKind', 'mobile_money')
            ->assertSet('provider', 'mtn')
            ->set('provider', 'moov')
            ->set('detail', '95 00 00 02')
            ->set('branch', (string) $this->cal)
            ->set('opening', '54 200')
            ->call('saveAccount')
            ->assertSet('editing', '')
            ->assertSee('Compte créé : Moov Money · 95 00 00 02.');

        $moov = Account::query()->where('provider', 'moov')->sole();
        expect($moov->branch_id)->toBe($this->cal)
            ->and(LedgerEntry::query()->where('account_id', $moov->id)->sum('amount_minor'))->toEqual(54200);
    });

    it('corrige le solde de départ en gardant la trace, et montre l\'erreur sous la case', function (): void {
        Livewire::actingAs($this->owner)->test(FinanceSettings::class)
            ->call('editAccount', $this->safeCal->public_id)
            ->assertSet('opening', '412000')
            ->set('opening', 'quatre cent')
            ->call('saveAccount')
            ->assertSet('errorField', 'opening')
            ->assertSee('Montant illisible')
            ->set('opening', '400 000')
            ->call('saveAccount')
            ->assertSee('Compte enregistré : Coffre.');

        expect(LedgerEntry::query()->where('account_id', $this->safeCal->id)->pluck('amount_minor')->all())->toBe([412000, -12000]);
    });

    it('choisit où arrivent les paiements, pour toutes les salles puis pour une salle', function (): void {
        $page = Livewire::actingAs($this->owner)->test(FinanceSettings::class)
            ->assertSeeHtmlInOrder(['Où arrivent les paiements de la caisse', 'Espèces', 'Tiroir de la caisse', 'Mobile Money', '→ MTN MoMo · 97 00 00 01', '→ À ranger'])
            ->call('setRoute', 'all', 'card', $this->bank->public_id)
            ->assertSee('Carte : réglage enregistré.')
            ->call('setRoute', (string) $this->fid, 'mobile_money', $this->momoCal->public_id)
            ->assertSee('appartient à une autre salle');

        expect(app(PaymentRoutes::class)->find($this->fid, RoutedMethod::Card)?->id)->toBe($this->bank->id);
        $page->call('setRoute', 'all', 'card', '');
        expect(app(PaymentRoutes::class)->route(null, RoutedMethod::Card))->toBeNull();
    });

    it('archive un compte depuis le tiroir et le remet en service', function (): void {
        Livewire::actingAs($this->owner)->test(FinanceSettings::class)
            ->call('editAccount', $this->kkia->public_id)
            ->call('archive', $this->kkia->public_id)
            ->assertSee('Compte archivé : KkiaPay.')
            ->assertSee('Afficher le compte archivé')
            ->set('showArchived', true)
            ->call('restore', $this->kkia->public_id)
            ->assertSee('Compte remis en service : KkiaPay.');

        expect($this->kkia->fresh()?->archived_at)->toBeNull();
    });

    it('propose les comptes de départ quand il n\'y en a aucun', function (): void {
        LedgerEntry::withoutEvents(fn () => LedgerEntry::query()->toBase()->delete());
        Account::query()->delete();

        Livewire::actingAs($this->owner)->test(FinanceSettings::class)
            ->assertSee('Commencer avec les comptes habituels')
            ->call('startAccounts')
            ->assertSee('7 comptes créés.');
    });

    it('refuse les réglages au gérant', function (): void {
        app(BranchContext::class)->set($this->cal);
        Livewire::actingAs($this->manager)->test(FinanceSettings::class)->assertForbidden();
    });
});
