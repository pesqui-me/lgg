<?php

declare(strict_types=1);

use App\Modules\Finance\Actions\AttachExpenseReceipt;
use App\Modules\Finance\Actions\CancelExpense;
use App\Modules\Finance\Actions\ProposeCategory;
use App\Modules\Finance\Actions\RecordExpense;
use App\Modules\Finance\Actions\ReviewCategory;
use App\Modules\Finance\Actions\SaveAccount;
use App\Modules\Finance\Actions\SaveApprovalRule;
use App\Modules\Finance\Actions\SaveCategory;
use App\Modules\Finance\Data\AccountInput;
use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\AccountProvider;
use App\Modules\Finance\Enums\CategoryFlow;
use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Livewire\ExpensesPage;
use App\Modules\Finance\Livewire\FinanceSettings;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\RecordCashOut;
use App\Modules\Sales\Data\CashOutInput;
use App\Modules\Sales\Enums\CashOutCategory;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('local');
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-16 08:30:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->cal));
    $this->other = app(InviteStaff::class)->handle(new NewStaff('Gérant Fidjrossè', 'gerant2@example.test', Role::Manager, $this->fid));
    $this->desk = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->cal));
    $this->safe = app(SaveAccount::class)->handle(new AccountInput(AccountKind::Safe, 'Coffre', $this->cal, null, '', opening: '100 000'));
    $this->momo = app(SaveAccount::class)->handle(new AccountInput(AccountKind::MobileMoney, '', $this->cal, AccountProvider::Mtn, '97 00 00 01'));
    $this->fidSafe = app(SaveAccount::class)->handle(new AccountInput(AccountKind::Safe, 'Coffre', $this->fid, null, ''));
    $this->bank = app(SaveAccount::class)->handle(new AccountInput(AccountKind::Bank, 'Banque', null, null, '', managersSee: true));
    // Les paliers d'accord ont leurs propres tests (ApprovalsTest) : ici, tout s'enregistre.
    app(SaveApprovalRule::class)->handle(null, 'on', false);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function cat(string $key): Category
{
    return Category::query()->where('key', $key)->firstOrFail();
}

function picture(): string
{
    $image = imagecreatetruecolor(400, 300);
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

function spend(object $test, string $amount, array $more = []): Expense
{
    return app(RecordExpense::class)->handle(new ExpenseInput(...array_merge([
        'kind' => ExpenseKind::Expense,
        'branchId' => $test->cal,
        'accountId' => $test->safe->public_id,
        'amount' => $amount,
        'categoryId' => cat('maintenance')->public_id,
        'label' => 'Courroie du tapis n° 3',
        'by' => $test->manager->id,
    ], $more)));
}

function balance(Account $account): int
{
    return app(Balances::class)->of($account->id);
}

describe('les catégories', function (): void {
    it('arrivent avec celles de NOGYM, sur deux niveaux, et celles de la caisse', function (): void {
        $groups = Category::query()->whereNull('parent_id')->where('flow', CategoryFlow::Out)->orderBy('position')->get();

        expect($groups->map->title()->all())->toBe(['Charges fixes', 'Fonctionnement', 'Personnel', 'Autre'])
            ->and(cat('transport')->path())->toBe('Fonctionnement › Transport');
        foreach (CashOutCategory::cases() as $c) {
            expect(Category::query()->where('key', $c->value)->whereNotNull('parent_id')->exists())->toBeTrue();
        }
    });

    it('se renomment, s\'ajoutent, refusent un doublon, et s\'archivent sans toucher aux dépenses', function (): void {
        $renamed = app(SaveCategory::class)->handle(cat('rent')->public_id, CategoryFlow::Out, cat('fixed')->public_id, 'Loyer et charges');
        expect($renamed->title())->toBe('Loyer et charges');

        $made = app(SaveCategory::class)->handle(null, CategoryFlow::Out, cat('operations')->public_id, 'Groupe électrogène');
        expect($made->path())->toBe('Fonctionnement › Groupe électrogène');
        expect(fn () => app(SaveCategory::class)->handle(null, CategoryFlow::Out, cat('operations')->public_id, 'transport'))->toThrow(FinanceRefused::class, 'existe déjà');

        $expense = spend($this, '5 000', ['categoryId' => $made->public_id]);
        app(ReviewCategory::class)->handle($made->public_id, ReviewCategory::ARCHIVE);
        expect($expense->fresh()->category?->title())->toBe('Groupe électrogène');
        expect(fn () => spend($this, '5 000', ['categoryId' => $made->public_id]))->toThrow(FinanceRefused::class, 'Choisissez la catégorie');
    });

    it('un gérant en propose une, s\'en sert tout de suite, la direction la garde', function (): void {
        $proposed = app(ProposeCategory::class)->handle(CategoryFlow::Out, cat('operations')->public_id, 'Gasoil', $this->manager->id);
        expect($proposed->isPending())->toBeTrue();

        spend($this, '15 000', ['categoryId' => $proposed->public_id, 'label' => 'Gasoil groupe']);
        expect(app(ProposeCategory::class)->handle(CategoryFlow::Out, cat('operations')->public_id, 'gasoil', $this->other->id)->id)->toBe($proposed->id);

        app(ReviewCategory::class)->handle($proposed->public_id, ReviewCategory::KEEP);
        expect($proposed->fresh()->isPending())->toBeFalse();
    });
});

describe('les dépenses', function (): void {
    it('sortent du compte choisi, avec le bénéficiaire, et se répartissent entre les salles', function (): void {
        $e = spend($this, '145 000', ['payee' => 'Ets Technofit', 'shares' => [$this->cal => 60, $this->fid => 40], 'accountId' => $this->bank->public_id]);

        expect(balance($this->bank))->toBe(-145000)
            ->and($e->shares->pluck('amount_minor', 'branch_id')->all())->toBe([$this->cal => 87000, $this->fid => 58000]);
        $entry = LedgerEntry::query()->where('kind', EntryKind::Expense)->sole();
        expect($entry->amount_minor)->toBe(-145000)
            ->and($entry->label)->toBe('Ets Technofit · Courroie du tapis n° 3');

        expect(fn () => spend($this, '1 000', ['shares' => [$this->cal => 60, $this->fid => 30]]))->toThrow(FinanceRefused::class, '90 %');
    });

    it('arrondit la répartition sans perdre un franc', function (): void {
        $e = spend($this, '1 000', ['shares' => [$this->cal => 33, $this->fid => 67]]);

        expect($e->shares->sum('amount_minor'))->toBe(1000)
            ->and($e->shares->firstWhere('branch_id', $this->cal)?->amount_minor)->toBe(330);
    });

    it('laissent un solde passer sous zéro, refusent un montant nul et un compte d\'une autre salle', function (): void {
        spend($this, '150 000');
        expect(balance($this->safe))->toBe(-50000);

        expect(fn () => spend($this, '0'))->toThrow(FinanceRefused::class, 'Indiquez un montant')
            ->and(fn () => spend($this, '1 000', ['accountId' => $this->fidSafe->public_id]))->toThrow(FinanceRefused::class, 'autre salle')
            ->and(fn () => spend($this, '1 000', ['label' => '']))->toThrow(FinanceRefused::class, 'pour quoi');
    });

    it('se datent jusqu\'à 31 jours en arrière ; au-delà, la direction ; jamais dans le futur', function (): void {
        $e = spend($this, '1 000', ['date' => '2026-11-20']);
        expect($e->occurred_on->toDateString())->toBe('2026-11-20')
            ->and(LedgerEntry::query()->latest('id')->first()?->occurred_at->toDateTimeString())->toBe('2026-11-20 11:00:00');

        expect(fn () => spend($this, '1 000', ['date' => '2026-11-01']))->toThrow(FinanceRefused::class, '31 jours')
            ->and(fn () => spend($this, '1 000', ['date' => '2026-12-17']))->toThrow(FinanceRefused::class, 'futur');
        expect(spend($this, '1 000', ['date' => '2026-10-01', 'by' => $this->owner->id, 'direction' => true])->occurred_on->toDateString())->toBe('2026-10-01');
    });

    it('gardent le justificatif, ou le reçoivent plus tard, une seule fois', function (): void {
        $with = spend($this, '20 000', ['photo' => picture()]);
        expect($with->photo_path)->not->toBeNull();
        Storage::disk('local')->assertExists((string) $with->photo_path);

        $without = spend($this, '20 000');
        app(AttachExpenseReceipt::class)->handle($without->public_id, picture());
        expect($without->fresh()->photo_path)->not->toBeNull();
        expect(fn () => app(AttachExpenseReceipt::class)->handle($without->public_id, picture()))->toThrow(FinanceRefused::class, 'déjà joint');
        expect(fn () => $without->fresh()->forceFill(['amount_minor' => 1])->save())->toThrow(LogicException::class);
    });

    it('s\'annulent dans les 15 minutes par leur auteur, avec l\'écriture inverse', function (): void {
        $e = spend($this, '12 000');

        expect(fn () => app(CancelExpense::class)->handle($e->public_id, $this->other->id))->toThrow(FinanceRefused::class);
        app(CancelExpense::class)->handle($e->public_id, $this->manager->id);
        expect(balance($this->safe))->toBe(100000)
            ->and($e->fresh()->isCancelled())->toBeTrue();

        $late = spend($this, '12 000');
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(16));
        expect(fn () => app(CancelExpense::class)->handle($late->public_id, $this->manager->id))->toThrow(FinanceRefused::class, '15 minutes');
    });

    it('les autres entrées arrivent sur le compte ; apport et prélèvement sont pour la direction', function (): void {
        app(RecordExpense::class)->handle(new ExpenseInput(ExpenseKind::Income, $this->cal, $this->momo->public_id, '50 000',
            categoryId: cat('room_rental')->public_id, label: 'Soirée zumba du samedi', by: $this->manager->id));
        expect(balance($this->momo))->toBe(50000);

        expect(fn () => app(RecordExpense::class)->handle(new ExpenseInput(ExpenseKind::OwnerOut, $this->cal, $this->safe->public_id, '10 000', by: $this->manager->id)))
            ->toThrow(FinanceRefused::class, 'direction');
        $out = app(RecordExpense::class)->handle(new ExpenseInput(ExpenseKind::OwnerOut, $this->cal, $this->safe->public_id, '10 000', by: $this->owner->id, direction: true));
        expect($out->label)->toBe('Prélèvement du propriétaire')
            ->and($out->category_id)->toBeNull()
            ->and(balance($this->safe))->toBe(90000);
    });
});

describe('les sorties de caisse', function (): void {
    it('sont reprises dans les dépenses de la salle, payées avec le tiroir, sans toucher aux comptes', function (): void {
        app(BranchContext::class)->set($this->cal);
        $session = openDrawer($this->desk->id, $this->cal, 20000);
        app(RecordCashOut::class)->handle($session, new CashOutInput(3000, CashOutCategory::Transport, 'Taxi-moto pour le livreur'), $this->desk->id);

        $e = Expense::query()->sole();
        expect($e->fromDrawer())->toBeTrue()
            ->and($e->account_id)->toBeNull()
            ->and($e->category?->path())->toBe('Fonctionnement › Transport')
            ->and($e->label)->toBe('Taxi-moto pour le livreur')
            ->and(LedgerEntry::query()->where('kind', EntryKind::Expense)->exists())->toBeFalse();
        expect(fn () => app(CancelExpense::class)->handle($e->public_id, $this->desk->id))->toThrow(FinanceRefused::class, 'depuis la caisse');
    });
});

describe('les écrans', function (): void {
    it('le gérant note une dépense avec sa photo, voit l\'avertissement, la liste du mois', function (): void {
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);

        Livewire::test(ExpensesPage::class)
            ->assertSee('Nouvelle opération')
            ->assertDontSee('Apport du propriétaire')
            ->set('amount', '120 000')
            ->set('account', $this->safe->public_id)
            ->assertSee('Le solde de ce compte passera à')
            ->assertSee('Justificatif demandé')
            ->set('category', cat('maintenance')->public_id)
            ->set('payee', 'Ets Technofit')
            ->set('label', 'Révision des vélos')
            ->set('photo', UploadedFile::fake()->createWithContent('facture.png', picture()))
            ->call('save')
            ->assertSet('amount', '')
            ->assertSee('Révision des vélos')
            ->assertSee('Ets Technofit')
            ->assertSee('Annuler (15 min)');

        expect(Expense::query()->sole()->photo_path)->not->toBeNull()
            ->and(balance($this->safe))->toBe(-20000);
    });

    it('« Sans justificatif » ne signale que ce qui dépasse le seuil de la salle', function (): void {
        spend($this, '4 000', ['label' => 'Ampoules du couloir']);
        spend($this, '30 000', ['label' => 'Courroie du tapis']);
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);

        Livewire::test(ExpensesPage::class)
            ->set('filter', 'no_receipt')
            ->assertSee('Courroie du tapis')
            ->assertDontSee('Ampoules du couloir');
    });

    it('le gérant de Fidjrossè ne voit pas les dépenses de Calavi', function (): void {
        spend($this, '9 000', ['label' => 'Ampoules Calavi']);
        $this->actingAs($this->other);
        app(BranchContext::class)->set($this->fid);

        Livewire::test(ExpensesPage::class)->assertDontSee('Ampoules Calavi')->assertSee('Rien de noté ce mois-ci.');
    });

    it('l\'accueil n\'y a pas accès', function (): void {
        $this->actingAs($this->desk);
        Livewire::test(ExpensesPage::class)->assertForbidden();
    });

    it('la direction garde une catégorie proposée et la renomme dans Réglages', function (): void {
        $proposed = app(ProposeCategory::class)->handle(CategoryFlow::Out, cat('operations')->public_id, 'Gasoil', $this->manager->id);
        $this->actingAs($this->owner);

        Livewire::test(FinanceSettings::class)
            ->assertSee('Proposée par Rachid Démo')
            ->call('reviewCategory', $proposed->public_id, 'keep')
            ->call('editCategory', $proposed->public_id)
            ->set('catName', 'Gasoil du groupe électrogène')
            ->call('saveCategory')
            ->assertSee('Gasoil du groupe électrogène')
            ->assertDontSee('Proposée par Rachid Démo');
    });
});
