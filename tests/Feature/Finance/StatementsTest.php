<?php

declare(strict_types=1);

use App\Modules\Finance\Actions\CancelExpense;
use App\Modules\Finance\Actions\CloseMonth;
use App\Modules\Finance\Actions\CorrectExpense;
use App\Modules\Finance\Actions\ReadStatement;
use App\Modules\Finance\Actions\RecordExpense;
use App\Modules\Finance\Actions\SaveAccount;
use App\Modules\Finance\Actions\SaveApprovalRule;
use App\Modules\Finance\Actions\ToggleEntryCheck;
use App\Modules\Finance\Data\AccountInput;
use App\Modules\Finance\Data\CorrectionInput;
use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Livewire\ExpensesPage;
use App\Modules\Finance\Livewire\FinanceSettings;
use App\Modules\Finance\Livewire\TreasuryPage;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseCorrection;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\Statement;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Finance\Queries\Budgets;
use App\Modules\Finance\Queries\Closings;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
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
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->cal));
    $this->safe = app(SaveAccount::class)->handle(new AccountInput(AccountKind::Safe, 'Coffre', $this->cal, null, '', opening: '900 000'));
    $this->momo = app(SaveAccount::class)->handle(new AccountInput(AccountKind::MobileMoney, 'MoMo Calavi', $this->cal, null, '', opening: '200 000'));
    $this->bank = app(SaveAccount::class)->handle(new AccountInput(AccountKind::Bank, 'Banque Démo', null, null, '', opening: '1 000 000'));
    app(SaveApprovalRule::class)->handle(null, 'on', false);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function stCat(string $key): Category
{
    return Category::query()->where('key', $key)->firstOrFail();
}

function stBalance(Account $account): int
{
    return app(Balances::class)->of($account->id);
}

function stSpend(object $test, string $amount = '40 000', array $more = []): Expense
{
    return app(RecordExpense::class)->handle(new ExpenseInput(...array_merge([
        'kind' => ExpenseKind::Expense,
        'branchId' => $test->cal,
        'accountId' => $test->safe->public_id,
        'amount' => $amount,
        'categoryId' => stCat('maintenance')->public_id,
        'label' => 'Réparation',
        'payee' => 'Atelier Démo',
        'by' => $test->manager->id,
    ], $more)));
}

function stSpent(object $test, string $key): ?int
{
    $cat = stCat($key);

    return app(Budgets::class)->spent([$test->cal], CarbonImmutable::parse('2026-12-01'))[$test->cal][$cat->parent_id ?? $cat->id] ?? null;
}

function stLater(): void
{
    CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(20));
}

describe('le relevé', function (): void {
    it("note qu'il est d'accord, sans rien écrire au registre", function (): void {
        $entries = LedgerEntry::query()->count();
        $s = app(ReadStatement::class)->handle($this->momo->public_id, '200 000', '', '', $this->manager->id);

        expect($s->balance_minor)->toBe(200_000)->and($s->expected_minor)->toBe(200_000)
            ->and($s->gap()->amountMinor)->toBe(0)->and($s->settled)->toBeNull()
            ->and(LedgerEntry::query()->count())->toBe($entries);
    });

    it("laisse l'écart visible sans toucher au solde", function (): void {
        $s = app(ReadStatement::class)->handle($this->momo->public_id, '195 000', '', 'à voir', $this->manager->id);

        expect($s->gap()->amountMinor)->toBe(-5_000)->and($s->settled)->toBeNull()->and($s->note)->toBe('à voir')
            ->and(stBalance($this->momo))->toBe(200_000);
    });

    it("note l'écart en frais bancaires : une vraie dépense, et le solde suit le relevé", function (): void {
        $s = app(ReadStatement::class)->handle($this->momo->public_id, '195 000', 'fee', '', $this->manager->id);
        $fee = Expense::query()->withoutGlobalScope('branch')->latest('id')->firstOrFail();

        expect($s->settled)->toBe(Statement::FEE)
            ->and($fee->amount_minor)->toBe(5_000)
            ->and($fee->category_id)->toBe(stCat('bank_fees')->id)
            ->and($fee->branch_id)->toBe($this->cal)
            ->and(stBalance($this->momo))->toBe(195_000)
            ->and(stSpent($this, 'bank_fees'))->toBe(5_000);
    });

    it('refuse des frais quand le relevé ne dit pas moins', function (): void {
        expect(fn () => app(ReadStatement::class)->handle($this->momo->public_id, '201 000', 'fee', '', $this->manager->id))
            ->toThrow(FinanceRefused::class, __('finance::finance.errors.statement_no_fee'));
        expect(Statement::query()->count())->toBe(0);
    });

    it("inscrit l'écart au journal (direction), dans les deux sens", function (): void {
        app(ReadStatement::class)->handle($this->bank->public_id, '1 012 500', 'adjust', 'intérêts', $this->owner->id, true);
        $line = LedgerEntry::query()->where('source_type', 'statement')->firstOrFail();

        expect($line->kind)->toBe(EntryKind::Count)->and($line->amount_minor)->toBe(12_500)
            ->and(stBalance($this->bank))->toBe(1_012_500);
    });

    it('ne se fait pas sur un coffre, ni avec un choix inconnu', function (): void {
        expect(fn () => app(ReadStatement::class)->handle($this->safe->public_id, '900 000'))
            ->toThrow(FinanceRefused::class, __('finance::finance.errors.statement_account'))
            ->and(fn () => app(ReadStatement::class)->handle($this->momo->public_id, '1', 'oups'))
            ->toThrow(FinanceRefused::class, __('finance::finance.errors.statement_settle'));
    });
});

describe('le pointage', function (): void {
    it('coche puis décoche une ligne, sur un compte visible seulement', function (): void {
        $entry = LedgerEntry::query()->where('account_id', $this->momo->id)->firstOrFail();
        $toggle = app(ToggleEntryCheck::class);

        expect($toggle->handle($entry->id, [$this->momo->id], $this->manager->id))->toBeTrue()
            ->and(DB::table('finance_entry_checks')->where('entry_id', $entry->id)->exists())->toBeTrue()
            ->and($toggle->handle($entry->id, [$this->momo->id], $this->manager->id))->toBeFalse()
            ->and(DB::table('finance_entry_checks')->count())->toBe(0)
            ->and(fn () => $toggle->handle($entry->id, [$this->safe->id]))
            ->toThrow(FinanceRefused::class, __('finance::finance.errors.entry_missing'));
    });
});

describe('corriger une dépense', function (): void {
    it("change de compte : l'ancienne est annulée par une écriture inverse, la bonne la remplace", function (): void {
        $old = stSpend($this);
        stLater();
        $new = app(CorrectExpense::class)->handle($old->public_id, new CorrectionInput('payé par MoMo', $this->manager->id, accountId: $this->momo->public_id));

        $old->refresh()->load(['cancellation', 'correction']);
        expect($old->isCancelled())->toBeTrue()
            ->and($old->correction?->replacement_id)->toBe($new->id)
            ->and($old->correction?->reason)->toBe('payé par MoMo')
            ->and($new->account_id)->toBe($this->momo->id)
            ->and($new->amount_minor)->toBe(40_000)
            ->and($new->payee)->toBe('Atelier Démo')
            ->and(stBalance($this->safe))->toBe(900_000)
            ->and(stBalance($this->momo))->toBe(160_000)
            ->and(LedgerEntry::query()->where('source_type', 'expense_correct')->value('note'))->toBe('payé par MoMo');
    });

    it('change le montant, garde la photo, et le budget ne compte que la bonne', function (): void {
        $old = stSpend($this);
        $old->update(['photo_path' => 'finance/receipts/demo.jpg', 'photo_added_at' => CarbonImmutable::now()]);
        stLater();
        $new = app(CorrectExpense::class)->handle($old->public_id, new CorrectionInput('faute de frappe', $this->manager->id, amount: '4 000'));

        expect($new->amount_minor)->toBe(4_000)->and($new->photo_path)->toBe('finance/receipts/demo.jpg')
            ->and(stBalance($this->safe))->toBe(896_000)
            ->and(stSpent($this, 'maintenance'))->toBe(4_000);
    });

    it('change la date, même plus vieille que 31 jours', function (): void {
        $old = stSpend($this, more: ['date' => '2026-10-10', 'by' => $this->owner->id, 'direction' => true]);
        stLater();
        $new = app(CorrectExpense::class)->handle($old->public_id, new CorrectionInput('mauvais jour', $this->manager->id, date: '2026-10-08'));

        expect($new->occurred_on->toDateString())->toBe('2026-10-08');
    });

    it('demande un motif, et refuse une correction qui ne change rien', function (): void {
        $old = stSpend($this);
        stLater();
        $correct = app(CorrectExpense::class);

        expect(fn () => $correct->handle($old->public_id, new CorrectionInput(' ', $this->manager->id, amount: '1 000')))
            ->toThrow(FinanceRefused::class, __('finance::finance.errors.correct_why'))
            ->and(fn () => $correct->handle($old->public_id, new CorrectionInput('rien', $this->manager->id, amount: '40000')))
            ->toThrow(FinanceRefused::class, __('finance::finance.errors.correct_nothing'));
    });

    it("par l'auteur, le gérant de la salle ou la direction ; pas deux fois", function (): void {
        $old = stSpend($this, more: ['by' => $this->owner->id, 'direction' => true]);
        stLater();
        $correct = app(CorrectExpense::class);

        expect(fn () => $correct->handle($old->public_id, new CorrectionInput('pas à moi', $this->other->id, amount: '1 000')))
            ->toThrow(FinanceRefused::class, __('finance::finance.errors.correct_not_yours'))
            ->and(fn () => $correct->handle($old->public_id, new CorrectionInput('pas à moi', $this->reception->id, amount: '1 000')))
            ->toThrow(FinanceRefused::class, __('finance::finance.errors.correct_not_yours'));

        $correct->handle($old->public_id, new CorrectionInput('le gérant', $this->manager->id, amount: '1 000'));
        expect(fn () => $correct->handle($old->public_id, new CorrectionInput('encore', $this->manager->id, amount: '2 000')))
            ->toThrow(FinanceRefused::class, __('finance::finance.errors.correct_done'));
    });

    it("ne refait pas demander l'accord si la correction ne coûte pas plus", function (): void {
        app(SaveApprovalRule::class)->handle(null, 'on', true);
        // Notée par l'accueil : le gérant doit la valider après coup.
        $old = stSpend($this, '60 000', ['by' => $this->reception->id]);
        expect($old->approval_level)->not->toBeNull();
        stLater();
        $new = app(CorrectExpense::class)->handle($old->public_id, new CorrectionInput('compte', $this->manager->id, accountId: $this->momo->public_id));

        expect($new->approval_level)->toBe($old->approval_level)
            ->and(fn () => app(CancelExpense::class)->handle($new->public_id, $this->manager->id))->not->toThrow(Throwable::class);
    });
});

describe('la clôture du mois', function (): void {
    it('bloque dépenses et corrections du mois clos, puis se rouvre', function (): void {
        $old = stSpend($this, more: ['date' => '2026-11-20']);
        stLater();
        app(CloseMonth::class)->handle('2026-11', $this->owner->id);

        expect(app(Closings::class)->isClosed(CarbonImmutable::parse('2026-11-05')))->toBeTrue()
            ->and(fn () => stSpend($this, more: ['date' => '2026-11-21']))
            ->toThrow(FinanceRefused::class, __('finance::finance.errors.month_closed'))
            ->and(fn () => app(CorrectExpense::class)->handle($old->public_id, new CorrectionInput('trop tard', $this->manager->id, amount: '1 000')))
            ->toThrow(FinanceRefused::class, __('finance::finance.errors.month_closed'))
            ->and(fn () => app(CorrectExpense::class)->handle($old->public_id, new CorrectionInput('vers clos', $this->manager->id, date: '2026-12-01')))
            ->toThrow(FinanceRefused::class, __('finance::finance.errors.month_closed'));

        app(CloseMonth::class)->handle('2026-11', $this->owner->id, false);
        expect(app(Closings::class)->isClosed(CarbonImmutable::parse('2026-11-05')))->toBeFalse()
            ->and(stSpend($this, more: ['date' => '2026-11-21'])->amount_minor)->toBe(40_000);
    });

    it('refuse le mois en cours, un mois déjà clos, et de rouvrir un mois ouvert', function (): void {
        $close = app(CloseMonth::class);
        expect(fn () => $close->handle('2026-12', $this->owner->id))->toThrow(FinanceRefused::class, __('finance::finance.errors.close_current'))
            ->and(fn () => $close->handle('2026-10', $this->owner->id, false))->toThrow(FinanceRefused::class, __('finance::finance.errors.close_not_closed'));
        $close->handle('2026-10', $this->owner->id);
        expect(fn () => $close->handle('2026-10', $this->owner->id))->toThrow(FinanceRefused::class, __('finance::finance.errors.close_done'));
    });
});

describe('les écrans', function (): void {
    it('le gérant compare MoMo avec son relevé et note les frais', function (): void {
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);

        Livewire::test(TreasuryPage::class, ['account' => $this->momo->public_id])
            ->assertSee(__('finance::finance.statement.open'))
            ->call('openStatement')
            ->assertSee(__('finance::finance.statement.title'))
            ->set('statementAmount', '195 000')
            ->call('saveStatement', 'fee')
            ->assertHasNoErrors()
            ->assertSee('Rachid Démo');

        expect(stBalance($this->momo))->toBe(195_000);
    });

    it("le gérant ne peut pas inscrire l'écart au journal", function (): void {
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);

        Livewire::test(TreasuryPage::class, ['account' => $this->momo->public_id])
            ->set('statementAmount', '195 000')
            ->call('saveStatement', 'adjust')
            ->assertForbidden();
    });

    it('le gérant corrige une dépense depuis la liste', function (): void {
        $old = stSpend($this);
        stLater();
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);

        Livewire::test(ExpensesPage::class)
            ->assertSee(__('finance::finance.correct.open'))
            ->call('startCorrect', $old->public_id)
            ->assertSee(__('finance::finance.correct.title'))
            ->set('cWhat', 'amount')
            ->set('cAmount', '35 000')
            ->set('cReason', 'remise obtenue')
            ->call('correct')
            ->assertSee(__('finance::finance.correct.done'))
            ->assertSee(__('finance::finance.correct.state_replacement'))
            ->assertSee('remise obtenue');

        expect(ExpenseCorrection::query()->count())->toBe(1)->and(stBalance($this->safe))->toBe(865_000);
    });

    it('la direction clôt novembre dans les Réglages', function (): void {
        $this->actingAs($this->owner);

        Livewire::test(FinanceSettings::class)
            ->assertSee(__('finance::finance.closing.title'))
            ->call('closeMonth', '2026-11', true)
            ->assertSee(__('finance::finance.closing.reopen'));

        expect(app(Closings::class)->closed())->toHaveCount(1);
    });
});
