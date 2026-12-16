<?php

declare(strict_types=1);

use App\Modules\Finance\Actions\AnswerApproval;
use App\Modules\Finance\Actions\AskExpense;
use App\Modules\Finance\Actions\CancelExpense;
use App\Modules\Finance\Actions\PayExpenseRequest;
use App\Modules\Finance\Actions\RecordExpense;
use App\Modules\Finance\Actions\SaveAccount;
use App\Modules\Finance\Actions\SaveApprovalRule;
use App\Modules\Finance\Actions\SetCategoryApproval;
use App\Modules\Finance\Actions\WithdrawExpenseRequest;
use App\Modules\Finance\Data\AccountInput;
use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\AccountProvider;
use App\Modules\Finance\Enums\ApprovalLevel;
use App\Modules\Finance\Enums\CategoryApproval;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Livewire\ApprovalsPanel;
use App\Modules\Finance\Livewire\ExpensesPage;
use App\Modules\Finance\Livewire\FinanceSettings;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Approval;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Finance\Queries\ApprovalRules;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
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
    $this->safe = app(SaveAccount::class)->handle(new AccountInput(AccountKind::Safe, 'Coffre', $this->cal, null, '', opening: '500 000'));
    $this->momo = app(SaveAccount::class)->handle(new AccountInput(AccountKind::MobileMoney, '', $this->cal, AccountProvider::Mtn, '97 00 00 01', opening: '300 000'));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function apCat(string $key): Category
{
    return Category::query()->where('key', $key)->firstOrFail();
}

function apBalance(Account $account): int
{
    return app(Balances::class)->of($account->id);
}

function apInput(object $test, string $amount, array $more = []): ExpenseInput
{
    return new ExpenseInput(...array_merge([
        'kind' => ExpenseKind::Expense,
        'branchId' => $test->cal,
        'accountId' => $test->safe->public_id,
        'amount' => $amount,
        'categoryId' => apCat('maintenance')->public_id,
        'label' => 'Révision des tapis',
        'payee' => 'Ets Technofit',
        'by' => $test->manager->id,
    ], $more));
}

describe('les paliers', function (): void {
    it('rien sous 25 000, le gérant jusqu\'à 100 000, la direction au-delà ; salaires toujours la direction', function (): void {
        $rules = app(ApprovalRules::class);
        $xof = fn (int $v): Money => Money::fromDecimal((string) $v, 'XOF');

        expect($rules->decide($this->cal, apCat('maintenance'), $xof(24_000))->level)->toBeNull()
            ->and($rules->decide($this->cal, apCat('maintenance'), $xof(25_000))->level)->toBe(ApprovalLevel::Manager)
            ->and($rules->decide($this->cal, apCat('maintenance'), $xof(25_000))->before)->toBeFalse()
            ->and($rules->decide($this->cal, apCat('maintenance'), $xof(100_000))->level)->toBe(ApprovalLevel::Manager)
            ->and($rules->decide($this->cal, apCat('maintenance'), $xof(100_001))->level)->toBe(ApprovalLevel::Direction)
            ->and($rules->decide($this->cal, apCat('maintenance'), $xof(100_001))->before)->toBeTrue()
            ->and($rules->decide($this->cal, apCat('salary'), $xof(5_000))->reason)->toBe('category_direction');
    });

    it('se règlent par salle, s\'éteignent, et les exceptions de catégorie restent', function (): void {
        $save = app(SaveApprovalRule::class);
        $rules = app(ApprovalRules::class);
        $save->handle($this->fid, 'free', 50_000);
        $save->handle($this->fid, 'high_before', false);

        expect($rules->decide($this->fid, apCat('maintenance'), Money::fromDecimal('40000', 'XOF'))->level)->toBeNull()
            ->and($rules->decide($this->cal, apCat('maintenance'), Money::fromDecimal('40000', 'XOF'))->level)->toBe(ApprovalLevel::Manager)
            ->and($rules->decide($this->fid, apCat('maintenance'), Money::fromDecimal('200000', 'XOF'))->before)->toBeFalse()
            ->and($rules->own($this->fid)['free'])->toBe(50_000)
            ->and($rules->own($this->cal)['free'])->toBeNull();

        $save->handle(null, 'on', false);
        app(SetCategoryApproval::class)->handle(apCat('rent')->public_id, CategoryApproval::DirectionAfter);
        expect($rules->decide($this->cal, apCat('maintenance'), Money::fromDecimal('900000', 'XOF'))->reason)->toBe('off')
            ->and($rules->decide($this->cal, apCat('salary'), Money::fromDecimal('1000', 'XOF'))->level)->toBe(ApprovalLevel::Direction)
            ->and($rules->decide($this->cal, apCat('rent'), Money::fromDecimal('1000', 'XOF'))->before)->toBeFalse()
            ->and(fn () => $save->handle(null, 'free', 12_345))->toThrow(FinanceRefused::class);
    });
});

describe('payer puis valider', function (): void {
    it('le gérant valide son propre palier : rien à demander', function (): void {
        $e = app(RecordExpense::class)->handle(apInput($this, '60 000'));

        expect($e->approval_level)->toBeNull()
            ->and(apBalance($this->safe))->toBe(440_000);
    });

    it('au palier de la direction en « payer puis valider » : payée, à valider, la direction prévenue', function (): void {
        app(SaveApprovalRule::class)->handle(null, 'high_before', false);
        $e = app(RecordExpense::class)->handle(apInput($this, '150 000'));

        expect($e->approval_level)->toBe(ApprovalLevel::Direction)
            ->and($e->awaitsApproval())->toBeTrue()
            ->and(apBalance($this->safe))->toBe(350_000)
            ->and(StaffNotification::query()->where('rule_code', 'finance.approval_asked.direction')->pluck('staff_id')->map(intval(...))->all())->toBe([$this->owner->id]);

        expect(fn () => app(AnswerApproval::class)->handle(Approval::EXPENSE, $e->public_id, true, $this->manager->id))->toThrow(FinanceRefused::class, 'la direction')
            ->and(fn () => app(AnswerApproval::class)->handle(Approval::EXPENSE, $e->public_id, false, $this->owner->id))->toThrow(FinanceRefused::class, 'Dites pourquoi');

        app(AnswerApproval::class)->handle(Approval::EXPENSE, $e->public_id, false, $this->owner->id, 'Trop cher, voir un autre réparateur');
        $e = $e->fresh(['approval', 'cancellation']);
        expect($e->awaitsApproval())->toBeFalse()
            ->and($e->approval?->decision)->toBe('no')
            ->and(apBalance($this->safe))->toBe(350_000)
            ->and(StaffNotification::query()->where('rule_code', 'finance.approval_refused.subject')->value('staff_id'))->toBe($this->manager->id)
            ->and(fn () => app(AnswerApproval::class)->handle(Approval::EXPENSE, $e->public_id, true, $this->owner->id))->toThrow(FinanceRefused::class, 'déjà');
    });

    it('annulée dans les 15 minutes, elle n\'attend plus de réponse', function (): void {
        app(SaveApprovalRule::class)->handle(null, 'high_before', false);
        $e = app(RecordExpense::class)->handle(apInput($this, '150 000'));
        app(CancelExpense::class)->handle($e->public_id, $this->manager->id);

        expect($e->fresh(['approval', 'cancellation'])->awaitsApproval())->toBeFalse();
    });
});

describe('demander avant de payer', function (): void {
    it('refuse de payer sans accord, demande, accorde, puis paie une seule fois', function (): void {
        expect(fn () => app(RecordExpense::class)->handle(apInput($this, '150 000')))->toThrow(FinanceRefused::class, "accorde d'abord");

        $request = app(AskExpense::class)->handle(apInput($this, '150 000'));
        expect($request->level)->toBe(ApprovalLevel::Direction)
            ->and($request->state())->toBe('pending')
            ->and(apBalance($this->safe))->toBe(500_000)
            ->and(fn () => app(PayExpenseRequest::class)->handle($request->public_id, $this->momo->public_id, $this->manager->id))->toThrow(FinanceRefused::class, 'pas accordée');

        app(AnswerApproval::class)->handle(Approval::REQUEST, $request->public_id, true, $this->owner->id);
        expect($request->fresh(['approval', 'expense'])->state())->toBe('granted')
            ->and(StaffNotification::query()->where('rule_code', 'finance.approval_granted.subject')->value('staff_id'))->toBe($this->manager->id);

        // Payée avec un autre compte que prévu : c'est permis.
        $paid = app(PayExpenseRequest::class)->handle($request->public_id, $this->momo->public_id, $this->manager->id);
        expect($paid->request_id)->toBe($request->id)
            ->and($paid->approval_level)->toBeNull()
            ->and(apBalance($this->momo))->toBe(150_000)
            ->and(apBalance($this->safe))->toBe(500_000)
            ->and($request->fresh(['approval', 'expense'])->state())->toBe('paid')
            ->and(fn () => app(PayExpenseRequest::class)->handle($request->public_id, $this->safe->public_id, $this->manager->id))->toThrow(FinanceRefused::class, 'déjà payée');
    });

    it('un salaire se demande toujours à la direction, et se répartit entre les salles', function (): void {
        $request = app(AskExpense::class)->handle(apInput($this, '40 000', [
            'categoryId' => apCat('staff_advance')->public_id, 'label' => 'Avance Koffi', 'payee' => 'Koffi Démo',
            'shares' => [$this->cal => 60, $this->fid => 40],
        ]));

        expect($request->level)->toBe(ApprovalLevel::Direction)
            ->and($request->shares)->toBe([(string) $this->cal => 60, (string) $this->fid => 40]);
        app(AnswerApproval::class)->handle(Approval::REQUEST, $request->public_id, true, $this->owner->id);
        $paid = app(PayExpenseRequest::class)->handle($request->public_id, $this->safe->public_id, $this->manager->id);
        expect($paid->shares->pluck('amount_minor', 'branch_id')->all())->toBe([$this->cal => 24_000, $this->fid => 16_000]);
    });

    it('seul son auteur retire une demande en attente ; le gérant d\'une autre salle ne la voit pas', function (): void {
        $request = app(AskExpense::class)->handle(apInput($this, '150 000'));
        expect(fn () => app(WithdrawExpenseRequest::class)->handle($request->public_id, $this->owner->id))->toThrow(FinanceRefused::class, 'Seule la personne');

        app(BranchContext::class)->set($this->fid);
        expect(ExpenseRequest::query()->count())->toBe(0);
        app(BranchContext::class)->set(null);

        app(WithdrawExpenseRequest::class)->handle($request->public_id, $this->manager->id);
        expect($request->fresh(['approval', 'expense'])->state())->toBe('withdrawn')
            ->and(fn () => app(AnswerApproval::class)->handle(Approval::REQUEST, $request->public_id, true, $this->owner->id))->toThrow(FinanceRefused::class, 'déjà');
    });

    it('la direction n\'a rien à demander', function (): void {
        expect(fn () => app(AskExpense::class)->handle(apInput($this, '150 000', ['by' => $this->owner->id, 'direction' => true])))->toThrow(FinanceRefused::class, 'rien à demander');

        $e = app(RecordExpense::class)->handle(apInput($this, '150 000', ['by' => $this->owner->id, 'direction' => true]));
        expect($e->approval_level)->toBeNull();
    });
});

describe('les écrans', function (): void {
    it('le gérant voit ce qui va se passer, envoie la demande, puis la paie une fois accordée', function (): void {
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);

        Livewire::test(ExpensesPage::class)
            ->set('amount', '30 000')
            ->set('category', apCat('maintenance')->public_id)
            ->assertSee('Enregistrée tout de suite')
            ->assertSee("c'est le gérant qui valide")
            ->set('amount', '150 000')
            ->set('account', $this->safe->public_id)
            ->assertSee('Demander avant de payer')
            ->assertSee('Envoyer la demande')
            ->set('label', 'Moteur du tapis n° 3')
            ->call('save')
            ->assertSee('Demande envoyée à la direction')
            ->assertSee('en attente de la direction');

        $request = ExpenseRequest::query()->sole();
        expect(apBalance($this->safe))->toBe(500_000);

        $this->actingAs($this->owner);
        app(BranchContext::class)->set(null);
        Livewire::test(ApprovalsPanel::class)
            ->assertSee('À accorder')
            ->assertSee('Moteur du tapis n° 3')
            ->call('answer', 'request', $request->public_id, true)
            ->assertSee('Réponse envoyée : accordée.')
            ->assertDontSee('Moteur du tapis n° 3');

        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);
        Livewire::test(ApprovalsPanel::class)->assertDontSee('À accorder');
        Livewire::test(ExpensesPage::class)
            ->assertSee('Accordée par Propriétaire Démo · à payer')
            ->call('startPay', $request->public_id)
            ->assertSet('payAccount', $this->safe->public_id)
            ->call('pay')
            ->assertSee('Accordée avant paiement par Propriétaire Démo');
        expect(apBalance($this->safe))->toBe(350_000);
    });

    it('la direction règle les paliers et les exceptions dans Réglages', function (): void {
        $this->actingAs($this->owner);

        Livewire::test(FinanceSettings::class)
            ->assertSee('Qui accorde une dépense')
            ->assertSee('Personnel › Salaire')
            ->call('setApproval', (string) $this->cal, 'free', '50000')
            ->call('setApproval', 'all', 'mid_before', 'yes')
            ->call('setCategoryApproval', apCat('rent')->public_id, 'direction_after')
            ->call('setCategoryApproval', apCat('salary')->public_id, '');

        $rules = app(ApprovalRules::class);
        expect($rules->effective($this->cal)['free'])->toBe(50_000)
            ->and($rules->effective($this->fid)['mid_before'])->toBeTrue()
            ->and(apCat('rent')->approval)->toBe(CategoryApproval::DirectionAfter)
            ->and(apCat('salary')->approval)->toBeNull();
    });

    it('le gérant ne règle pas les paliers', function (): void {
        $this->actingAs($this->manager);

        Livewire::test(FinanceSettings::class)->assertForbidden();
        expect(Expense::query()->count())->toBe(0);
    });
});
