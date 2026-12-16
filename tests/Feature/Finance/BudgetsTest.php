<?php

declare(strict_types=1);

use App\Modules\Finance\Actions\CancelExpense;
use App\Modules\Finance\Actions\CopyBudgets;
use App\Modules\Finance\Actions\PostCashOut;
use App\Modules\Finance\Actions\RecordExpense;
use App\Modules\Finance\Actions\SaveAccount;
use App\Modules\Finance\Actions\SaveApprovalRule;
use App\Modules\Finance\Actions\SaveFinanceRule;
use App\Modules\Finance\Actions\SetBudget;
use App\Modules\Finance\Data\AccountInput;
use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Livewire\BudgetsPage;
use App\Modules\Finance\Models\Budget;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Queries\Budgets;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Events\CashOutRecorded;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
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
    $this->safe = app(SaveAccount::class)->handle(new AccountInput(AccountKind::Safe, 'Coffre', $this->cal, null, '', opening: '900 000'));
    // Les paliers d'accord ne sont pas le sujet ici.
    app(SaveApprovalRule::class)->handle(null, 'on', false);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function bgCat(string $key): Category
{
    return Category::query()->where('key', $key)->firstOrFail();
}

function bgSpend(object $test, string $amount, string $category = 'maintenance', array $more = []): Expense
{
    return app(RecordExpense::class)->handle(new ExpenseInput(...array_merge([
        'kind' => ExpenseKind::Expense,
        'branchId' => $test->cal,
        'accountId' => $test->safe->public_id,
        'amount' => $amount,
        'categoryId' => bgCat($category)->public_id,
        'label' => 'Réparation',
        'by' => $test->manager->id,
    ], $more)));
}

function bgAlerts(string $key): array
{
    return StaffNotification::query()->where('event_key', $key)->orderBy('staff_id')->pluck('staff_id')->map(intval(...))->all();
}

describe('les budgets', function (): void {
    it('se posent, se changent et se retirent par salle, catégorie et mois', function (): void {
        $set = app(SetBudget::class);
        $set->handle($this->cal, bgCat('maintenance')->public_id, '2026-12', '150 000', $this->owner->id);
        $set->handle($this->cal, bgCat('maintenance')->public_id, '2026-12', '120 000', $this->owner->id);

        expect(Budget::query()->withoutGlobalScope('branch')->count())->toBe(1)
            ->and(Budget::query()->withoutGlobalScope('branch')->value('amount_minor'))->toBe(120_000);

        $set->handle($this->cal, bgCat('maintenance')->public_id, '2026-12', '', $this->owner->id);
        expect(Budget::query()->withoutGlobalScope('branch')->count())->toBe(0);

        expect(fn () => $set->handle($this->cal, bgCat('room_rental')->public_id, '2026-12', '10 000'))->toThrow(FinanceRefused::class)
            ->and(fn () => $set->handle($this->cal, bgCat('rent')->public_id, '2026-13', '10 000'))->toThrow(FinanceRefused::class);
    });

    it('comptent la part de chaque salle, les sous-catégories dans leur parent, et pas les dépenses annulées', function (): void {
        bgSpend($this, '40 000');
        bgSpend($this, '10 000', 'upkeep');
        bgSpend($this, '60 000', 'telecom', ['shares' => [$this->cal => 60, $this->fid => 40]]);
        $cancelled = bgSpend($this, '5 000');
        app(CancelExpense::class)->handle($cancelled->public_id, $this->manager->id);
        bgSpend($this, '7 000', 'maintenance', ['date' => '2026-11-30']);

        $spent = app(Budgets::class)->spent([$this->cal, $this->fid], CarbonImmutable::parse('2026-12-01'));
        $operations = bgCat('maintenance')->parent_id;

        expect($spent[$this->cal][bgCat('maintenance')->id])->toBe(40_000)
            ->and($spent[$this->cal][$operations])->toBe(50_000)
            ->and($spent[$this->cal][bgCat('telecom')->id])->toBe(36_000)
            ->and($spent[$this->fid][bgCat('telecom')->id])->toBe(24_000);
    });

    it('se reprennent du mois précédent sans rien écraser', function (): void {
        $set = app(SetBudget::class);
        $set->handle($this->cal, bgCat('maintenance')->public_id, '2026-11', '150 000');
        $set->handle($this->cal, bgCat('telecom')->public_id, '2026-11', '50 000');
        $set->handle($this->cal, bgCat('telecom')->public_id, '2026-12', '45 000');

        expect(app(CopyBudgets::class)->handle($this->cal, '2026-11', '2026-12', $this->owner->id))->toBe(1);
        $dec = app(Budgets::class)->of([$this->cal], CarbonImmutable::parse('2026-12-01'))->mapWithKeys(fn (Budget $b): array => [$b->category->key => $b->amount_minor])->all();
        expect($dec)->toEqualCanonicalizing(['maintenance' => 150_000, 'telecom' => 45_000]);

        expect(fn () => app(CopyBudgets::class)->handle($this->cal, '2026-11', '2026-12'))->toThrow(FinanceRefused::class)
            ->and(fn () => app(CopyBudgets::class)->handle($this->fid, '2026-11', '2026-12'))->toThrow(FinanceRefused::class);
    });
});

describe('les alertes', function (): void {
    it('préviennent à 80 % puis au dépassement, une fois chacune, sans rien bloquer', function (): void {
        app(SetBudget::class)->handle($this->cal, bgCat('maintenance')->public_id, '2026-12', '100 000');

        bgSpend($this, '70 000');
        expect(bgAlerts('finance.budget_reached'))->toBe([]);

        bgSpend($this, '15 000');
        expect(bgAlerts('finance.budget_reached'))->toBe([$this->owner->id, $this->manager->id]);

        bgSpend($this, '5 000');
        expect(bgAlerts('finance.budget_reached'))->toHaveCount(2);

        $paid = bgSpend($this, '20 000');
        expect($paid->amount_minor)->toBe(20_000)
            ->and(bgAlerts('finance.budget_over'))->toBe([$this->owner->id, $this->manager->id])
            ->and(StaffNotification::query()->where('event_key', 'finance.budget_over')->first()?->data['pct'])->toBe(110);

        bgSpend($this, '1 000');
        expect(bgAlerts('finance.budget_over'))->toHaveCount(2);
    });

    it('suivent le seuil de la salle, et le budget de la catégorie du dessus', function (): void {
        app(SaveFinanceRule::class)->handle($this->cal, 'budget', 0, $this->owner->id);
        $operations = Category::query()->findOrFail(bgCat('maintenance')->parent_id);
        app(SetBudget::class)->handle($this->cal, $operations->public_id, '2026-12', '50 000');

        bgSpend($this, '45 000', 'upkeep');
        expect(bgAlerts('finance.budget_reached'))->toBe([]);

        bgSpend($this, '10 000');
        expect(bgAlerts('finance.budget_over'))->toBe([$this->owner->id, $this->manager->id]);
    });

    it('comptent aussi les sorties de caisse', function (): void {
        app(SetBudget::class)->handle($this->cal, bgCat('transport')->public_id, '2026-12', '10 000');
        app(PostCashOut::class)->handle(new CashOutRecorded('demo-out-1', $this->cal, 'transport', '', 'Taxi pour la banque', 12_000, 'XOF', false, CarbonImmutable::now(), $this->manager->id));

        expect(bgAlerts('finance.budget_over'))->toBe([$this->owner->id, $this->manager->id]);
    });
});

describe('les écrans', function (): void {
    it('la direction pose un budget dans la case et reprend le mois précédent', function (): void {
        app(SetBudget::class)->handle($this->fid, bgCat('rent')->public_id, '2026-11', '350 000');
        bgSpend($this, '30 000');
        $this->actingAs($this->owner);
        app(BranchContext::class)->set(null);

        Livewire::test(BudgetsPage::class)
            ->assertSee('Budgets de décembre 2026')
            ->assertSee('Reprendre les budgets de novembre')
            ->set('adding', bgCat('maintenance')->public_id)
            ->assertSee('dépensés · pas de budget')
            ->call('edit', $this->cal.':'.bgCat('maintenance')->public_id)
            ->set('cellAmount', '100 000')
            ->call('save')
            ->assertSet('cell', '')
            ->assertSee('30 %')
            ->call('copy', '2026-11')
            ->assertSee('1 budget repris.');

        expect(Budget::query()->withoutGlobalScope('branch')->whereDate('month', '2026-12-01')->count())->toBe(2);
    });

    it('le gérant voit les budgets de sa salle seulement, sans les modifier', function (): void {
        app(SetBudget::class)->handle($this->cal, bgCat('maintenance')->public_id, '2026-12', '100 000');
        app(SetBudget::class)->handle($this->fid, bgCat('telecom')->public_id, '2026-12', '50 000');
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);

        Livewire::test(BudgetsPage::class)
            ->assertSee('Maintenance')
            ->assertDontSee('Internet')
            ->assertDontSee('Ajouter une catégorie')
            ->call('edit', $this->cal.':'.bgCat('maintenance')->public_id)
            ->assertForbidden();
    });
});
