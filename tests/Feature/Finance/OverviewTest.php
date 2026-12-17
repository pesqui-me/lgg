<?php

declare(strict_types=1);

use App\Modules\Finance\Actions\RecordExpense;
use App\Modules\Finance\Actions\SaveAccount;
use App\Modules\Finance\Actions\SaveApprovalRule;
use App\Modules\Finance\Actions\SaveRecurring;
use App\Modules\Finance\Actions\SetBudget;
use App\Modules\Finance\Actions\SetCategoryLedgerAccount;
use App\Modules\Finance\Data\AccountInput;
use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Data\RecurringInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Livewire\FinanceSettings;
use App\Modules\Finance\Livewire\OverviewPage;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Queries\Overview;
use App\Modules\Finance\Support\Ledger;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use App\Support\Spreadsheet\SpreadsheetWriter;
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
    $this->safe = app(SaveAccount::class)->handle(new AccountInput(AccountKind::Safe, 'Coffre Calavi', $this->cal, null, '', opening: '500 000'));
    $this->fidSafe = app(SaveAccount::class)->handle(new AccountInput(AccountKind::Safe, 'Coffre Fidjrossè', $this->fid, null, '', opening: '300 000'));
    app(SaveApprovalRule::class)->handle(null, 'on', false);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function ovCat(string $key): Category
{
    return Category::query()->where('key', $key)->firstOrFail();
}

function ovSpend(object $test, string $amount, string $date, string $category = 'maintenance', array $more = []): Expense
{
    return app(RecordExpense::class)->handle(new ExpenseInput(...array_merge([
        'kind' => ExpenseKind::Expense,
        'branchId' => $test->cal,
        'accountId' => $test->safe->public_id,
        'amount' => $amount,
        'date' => $date,
        'categoryId' => $category !== '' ? ovCat($category)->public_id : '',
        'label' => 'Réparation',
        'by' => $test->owner->id,
        'direction' => true,
    ], $more)));
}

function ovSale(Account $account, int $amount, string $at): void
{
    app(Ledger::class)->post($account, EntryKind::Sale, $amount, 'XOF', CarbonImmutable::parse($at), $account->branch_id, ['label' => 'Vente démo']);
}

function ovXlsx(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'ovx');
    file_put_contents($path, $content);
    $zip = new ZipArchive;
    $zip->open($path);
    $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($path);

    return $xml;
}

describe('les chiffres', function (): void {
    it("compte l'entré et le sorti, sans virements ni apports, salle par salle", function (): void {
        ovSale($this->safe, 120_000, '2026-12-03 10:00:00');
        ovSale($this->fidSafe, 80_000, '2026-12-04 10:00:00');
        ovSpend($this, '40 000', '2026-12-05');
        ovSpend($this, '10 000', '2026-12-06', 'other_income', ['kind' => ExpenseKind::Income, 'label' => 'Location de la salle']);
        ovSpend($this, '200 000', '2026-12-07', '', ['kind' => ExpenseKind::OwnerIn, 'label' => 'Apport']);
        $from = CarbonImmutable::parse('2026-12-01 00:00', 'Africa/Porto-Novo');
        $to = CarbonImmutable::now('Africa/Porto-Novo');

        expect(app(Overview::class)->flows([$this->cal, $this->fid], 'XOF', $from, $to))->toBe(['in' => 210_000, 'out' => 40_000])
            ->and(app(Overview::class)->flows([$this->cal], 'XOF', $from, $to))->toBe(['in' => 130_000, 'out' => 40_000]);
    });

    it('range les sorties par catégorie, avec la même période du mois dernier', function (): void {
        ovSpend($this, '40 000', '2026-12-05');
        ovSpend($this, '90 000', '2026-12-02', 'rent', ['label' => 'Loyer']);
        ovSpend($this, '30 000', '2026-11-10');
        ovSpend($this, '99 000', '2026-11-28', more: ['label' => 'Après le 16 : pas dans la comparaison']);
        $rows = app(Overview::class)->byCategory([$this->cal], CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-16'));

        expect(array_map(fn (array $r): array => [$r['category']->key, $r['amount'], $r['previous']], $rows))
            ->toBe([['rent', 90_000, 0], ['maintenance', 40_000, 30_000]])
            ->and(Overview::change(130, 100))->toBe(30)->and(Overview::change(5, 0))->toBeNull();
    });
});

describe("l'écran", function (): void {
    it('montre à la direction le total, ce qui est à payer, les budgets à surveiller et les catégories', function (): void {
        ovSpend($this, '95 000', '2026-12-05');
        app(SetBudget::class)->handle($this->cal, ovCat('maintenance')->public_id, '2026-12', '100 000', $this->owner->id);
        app(SaveRecurring::class)->handle(new RecurringInput($this->cal, ovCat('utilities')->public_id, 'Électricité démo', '60 000', 20, startsOn: '2026-12', accountId: $this->safe->public_id, by: $this->owner->id));
        $this->actingAs($this->owner);

        Livewire::test(OverviewPage::class)
            ->assertSee(__('finance::finance.overview.total'))
            ->assertSee('Coffre Calavi')->assertSee('Coffre Fidjrossè')
            ->assertSee('Électricité démo')
            ->assertSee('95 %')
            ->assertSee(__('finance::finance.categories.maintenance'))
            ->assertSee(__('finance::finance.overview.export'));
    });

    it('montre au gérant sa salle seulement', function (): void {
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);

        Livewire::test(OverviewPage::class)
            ->assertSee('Coffre Calavi')->assertDontSee('Coffre Fidjrossè');
    });

    it("est l'entrée du menu Trésorerie", function (): void {
        $this->actingAs($this->owner)->get(route('finance.overview'))->assertOk()->assertSee(__('finance::finance.tabs.overview'));
    });
});

describe("l'export pour le comptable", function (): void {
    it('sort les opérations de la période, avec catégorie, compte SYSCOHADA et montants en nombres', function (): void {
        app(SetCategoryLedgerAccount::class)->handle(ovCat('maintenance')->public_id, '6 24');
        ovSpend($this, '40 000', '2026-12-05', more: ['label' => 'Révision des vélos']);
        ovSpend($this, '7 000', '2026-11-05', more: ['label' => 'Hors période']);
        $this->actingAs($this->owner);

        $response = $this->get(route('finance.export', ['du' => '2026-12-01', 'au' => '2026-12-16']))->assertOk();
        $xml = ovXlsx((string) $response->streamedContent());

        expect($xml)->toContain('Révision des vélos')->toContain('624')->toContain('<v>40000</v>')
            ->toContain(__('finance::finance.categories.maintenance'))
            ->not->toContain('Hors période');
    });

    it("ne sort au gérant que les comptes qu'il voit", function (): void {
        ovSale($this->fidSafe, 80_000, '2026-12-04 10:00:00');
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);

        $xml = ovXlsx((string) $this->get(route('finance.export', ['du' => '2026-12-01', 'au' => '2026-12-16']))->assertOk()->streamedContent());
        expect($xml)->toContain('Coffre Calavi')->not->toContain('Coffre Fidjrossè');
    });

    it('le compte SYSCOHADA se pose, se nettoie, se retire, et refuse autre chose que des chiffres', function (): void {
        $set = app(SetCategoryLedgerAccount::class);
        expect($set->handle(ovCat('rent')->public_id, ' 6 22 ')->ledger_account)->toBe('622')
            ->and($set->handle(ovCat('rent')->public_id, '')->ledger_account)->toBeNull()
            ->and(fn () => $set->handle(ovCat('rent')->public_id, 'loyer'))->toThrow(FinanceRefused::class, __('finance::finance.errors.ledger_account'));

        $this->actingAs($this->owner);
        Livewire::test(FinanceSettings::class)->call('setLedgerAccount', ovCat('rent')->public_id, '6052')
            ->assertSee(__('finance::finance.settings.categories.ledger_saved', ['category' => ovCat('rent')->title()]));
        expect(ovCat('rent')->ledger_account)->toBe('6052');
    });

    it('le tableur écrit les nombres à virgule comme des nombres, le reste en texte', function (): void {
        $path = SpreadsheetWriter::xlsx(['A', 'B'], [['00123', 1500.5]]);
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        expect($xml)->toContain('<t xml:space="preserve">00123</t>')->toContain('<v>1500.5</v>');
    });
});
