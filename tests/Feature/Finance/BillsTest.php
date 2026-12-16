<?php

declare(strict_types=1);

use App\Modules\Finance\Actions\AnswerApproval;
use App\Modules\Finance\Actions\ArchiveRecurring;
use App\Modules\Finance\Actions\PayBill;
use App\Modules\Finance\Actions\PayExpenseRequest;
use App\Modules\Finance\Actions\RecordExpense;
use App\Modules\Finance\Actions\RemindBills;
use App\Modules\Finance\Actions\SaveAccount;
use App\Modules\Finance\Actions\SaveFinanceRule;
use App\Modules\Finance\Actions\SaveRecurring;
use App\Modules\Finance\Actions\SkipBill;
use App\Modules\Finance\Data\AccountInput;
use App\Modules\Finance\Data\Bill;
use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Data\RecurringInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Livewire\BillsPage;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Finance\Models\Recurring;
use App\Modules\Finance\Queries\Bills;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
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
    $this->fidSafe = app(SaveAccount::class)->handle(new AccountInput(AccountKind::Safe, 'Coffre', $this->fid, null, '', opening: '900 000'));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function blCat(string $key): Category
{
    return Category::query()->where('key', $key)->firstOrFail();
}

/** Une dépense qui revient à Calavi (loyer de 80 000 le 20 du mois par défaut). */
function blRecurring(object $test, array $more = []): Recurring
{
    return app(SaveRecurring::class)->handle(new RecurringInput(...array_merge([
        'branchId' => $test->cal,
        'categoryId' => blCat('rent')->public_id,
        'label' => 'Loyer',
        'amount' => '80 000',
        'day' => 20,
        'startsOn' => '2026-12',
        'accountId' => $test->safe->public_id,
        'payee' => 'Propriétaire Démo',
        'by' => $test->owner->id,
    ], $more)));
}

function blBill(Recurring $r, string $month, ?string $now = null): Bill
{
    $bill = app(Bills::class)->bills(collect([$r->fresh()]), CarbonImmutable::parse($month.'-01'), $now !== null ? CarbonImmutable::parse($now) : null)->first();
    expect($bill)->not->toBeNull();

    return $bill;
}

describe('les échéances', function (): void {
    it('reviennent tous les 1, 2, 3, 6 ou 12 mois à partir du mois de début, et s\'arrêtent au mois de fin', function (): void {
        $quarter = blRecurring($this, ['label' => 'Contrat de maintenance', 'everyMonths' => 3, 'startsOn' => '2026-11', 'endsOn' => '2027-05']);
        $due = fn (string $m): bool => $quarter->dueIn(CarbonImmutable::parse($m.'-01'));

        expect($due('2026-10'))->toBeFalse()
            ->and($due('2026-11'))->toBeTrue()
            ->and($due('2026-12'))->toBeFalse()
            ->and($due('2027-02'))->toBeTrue()
            ->and($due('2027-05'))->toBeTrue()
            ->and($due('2027-08'))->toBeFalse();

        expect(fn () => blRecurring($this, ['everyMonths' => 4]))->toThrow(FinanceRefused::class)
            ->and(fn () => blRecurring($this, ['day' => 29]))->toThrow(FinanceRefused::class)
            ->and(fn () => blRecurring($this, ['startsOn' => '2027-01', 'endsOn' => '2026-12']))->toThrow(FinanceRefused::class);
    });

    it('« le dernier jour » tombe le 28 ou 29 février et le 31 décembre', function (): void {
        $salary = blRecurring($this, ['label' => 'Salaires', 'categoryId' => blCat('salary')->public_id, 'day' => Recurring::LAST_DAY]);

        expect($salary->dueDate(CarbonImmutable::parse('2027-02-01'))->toDateString())->toBe('2027-02-28')
            ->and($salary->dueDate(CarbonImmutable::parse('2028-02-01'))->toDateString())->toBe('2028-02-29')
            ->and($salary->dueDate(CarbonImmutable::parse('2026-12-01'))->toDateString())->toBe('2026-12-31');
    });

    it('sont « bientôt » dans le délai de rappel de la salle, puis « en retard », sans rien stocker', function (): void {
        $rent = blRecurring($this);

        expect(blBill($rent, '2026-12', '2026-12-16 08:30:00')->state)->toBe(Bill::LATER)
            ->and(blBill($rent, '2026-12', '2026-12-17 08:30:00')->state)->toBe(Bill::SOON)
            ->and(blBill($rent, '2026-12', '2026-12-21 08:30:00')->state)->toBe(Bill::LATE);

        app(SaveFinanceRule::class)->handle($this->cal, 'bill', 7, $this->owner->id);
        expect(blBill($rent, '2026-12', '2026-12-16 08:30:00')->state)->toBe(Bill::SOON);
    });
});

describe('payer', function (): void {
    it('en un geste : une dépense ordinaire, liée à son mois, et une seule fois', function (): void {
        $rent = blRecurring($this);
        $paid = app(PayBill::class)->handle($rent->public_id, '2026-12', $this->safe->public_id, '', $this->manager->id);

        expect($paid)->toBeInstanceOf(Expense::class)
            ->and($paid->amount_minor)->toBe(80_000)
            ->and($paid->label)->toBe('Loyer')
            ->and($paid->recurring_id)->toBe($rent->id)
            ->and($paid->recurring_month->toDateString())->toBe('2026-12-01')
            ->and(blBill($rent, '2026-12')->state)->toBe(Bill::PAID)
            ->and(blBill($rent, '2027-01')->state)->toBe(Bill::LATER);

        expect(fn () => app(PayBill::class)->handle($rent->public_id, '2026-12', $this->safe->public_id, '', $this->manager->id))
            ->toThrow(FinanceRefused::class, 'déjà payée');
    });

    it('un montant variable se saisit au paiement ; la répartition entre salles est reprise', function (): void {
        $power = blRecurring($this, ['label' => 'Électricité', 'categoryId' => blCat('utilities')->public_id, 'amount' => '60 000', 'variable' => true, 'shares' => [$this->cal => 60, $this->fid => 40]]);
        $paid = app(PayBill::class)->handle($power->public_id, '2026-12', $this->safe->public_id, '57 300', $this->owner->id, direction: true);

        expect($paid->amount_minor)->toBe(57_300)
            ->and($paid->shares()->orderBy('branch_id')->pluck('percent', 'branch_id')->map(intval(...))->all())->toBe([$this->cal => 60, $this->fid => 40]);
    });

    it('au-delà du palier, une demande part pour accord ; une fois accordée elle paie la même échéance', function (): void {
        $works = blRecurring($this, ['label' => 'Contrat de maintenance', 'categoryId' => blCat('maintenance')->public_id, 'amount' => '150 000']);
        $asked = app(PayBill::class)->handle($works->public_id, '2026-12', $this->safe->public_id, '', $this->manager->id);

        expect($asked)->toBeInstanceOf(ExpenseRequest::class)
            ->and($asked->recurring_id)->toBe($works->id)
            ->and(blBill($works, '2026-12')->state)->toBe(Bill::ASKED);
        expect(fn () => app(PayBill::class)->handle($works->public_id, '2026-12', $this->safe->public_id, '', $this->manager->id))->toThrow(FinanceRefused::class);

        app(AnswerApproval::class)->handle('request', $asked->public_id, true, $this->owner->id);
        $paid = app(PayExpenseRequest::class)->handle($asked->public_id, $this->safe->public_id, $this->manager->id);

        expect($paid->recurring_id)->toBe($works->id)
            ->and(blBill($works, '2026-12')->state)->toBe(Bill::PAID);
    });

    it('une dépense saisie à la main ne compte pas pour l\'échéance', function (): void {
        $rent = blRecurring($this);
        app(RecordExpense::class)->handle(new ExpenseInput(
            kind: ExpenseKind::Expense, branchId: $this->cal, accountId: $this->safe->public_id, amount: '80 000',
            categoryId: blCat('rent')->public_id, label: 'Loyer', by: $this->manager->id,
        ));

        expect(blBill($rent, '2026-12')->state)->toBe(Bill::LATER);
    });
});

describe('pas ce mois-ci', function (): void {
    it('se note avec un motif, empêche de payer, et se remet', function (): void {
        $rent = blRecurring($this);
        app(SkipBill::class)->handle($rent->public_id, '2026-12', $this->manager->id, 'payé en avance en novembre');

        $bill = blBill($rent, '2026-12');
        expect($bill->state)->toBe(Bill::SKIPPED)
            ->and($bill->skip?->note)->toBe('payé en avance en novembre');
        expect(fn () => app(PayBill::class)->handle($rent->public_id, '2026-12', $this->safe->public_id, '', $this->manager->id))
            ->toThrow(FinanceRefused::class, 'pas ce mois-ci');
        expect(fn () => app(SkipBill::class)->handle($rent->public_id, '2027-01', $this->manager->id))->not->toThrow(FinanceRefused::class);

        app(SkipBill::class)->handle($rent->public_id, '2026-12', $this->manager->id, skip: false);
        expect(blBill($rent, '2026-12')->state)->toBe(Bill::LATER);
    });

    it('refuse un mois où rien n\'est dû', function (): void {
        $quarter = blRecurring($this, ['everyMonths' => 3, 'startsOn' => '2026-11']);

        expect(fn () => app(SkipBill::class)->handle($quarter->public_id, '2026-12', $this->manager->id))->toThrow(FinanceRefused::class);
    });
});

describe('les rappels', function (): void {
    it('préviennent la direction et le gérant une fois par échéance, et se ferment au paiement', function (): void {
        $rent = blRecurring($this);
        $remind = app(RemindBills::class);

        expect($remind->handle(CarbonImmutable::parse('2026-12-16 08:30:00')))->toBe(0)
            ->and($remind->handle(CarbonImmutable::parse('2026-12-17 08:30:00')))->toBe(1)
            ->and($remind->handle(CarbonImmutable::parse('2026-12-21 08:30:00')))->toBe(0);

        $sent = StaffNotification::query()->where('event_key', 'finance.bill_due')->get();
        expect($sent->pluck('staff_id')->map(intval(...))->sort()->values()->all())->toBe([$this->owner->id, $this->manager->id])
            ->and($sent->every(fn (StaffNotification $n): bool => $n->resolved_at === null))->toBeTrue();

        app(PayBill::class)->handle($rent->public_id, '2026-12', $this->safe->public_id, '', $this->manager->id);
        expect(StaffNotification::query()->where('event_key', 'finance.bill_due')->whereNull('resolved_at')->count())->toBe(0);
    });

    it('oublient les dépenses arrêtées et celles déjà payées', function (): void {
        $rent = blRecurring($this);
        $internet = blRecurring($this, ['label' => 'Internet', 'categoryId' => blCat('telecom')->public_id, 'amount' => '25 000', 'day' => 18]);
        app(ArchiveRecurring::class)->handle($rent->public_id);
        app(PayBill::class)->handle($internet->public_id, '2026-12', $this->safe->public_id, '', $this->manager->id);

        expect(app(RemindBills::class)->handle(CarbonImmutable::parse('2026-12-19 08:30:00')))->toBe(0);
    });
});

describe('les écrans', function (): void {
    it('une dépense arrêtée disparaît du mois, sauf ce qui a déjà été payé', function (): void {
        $rent = blRecurring($this);
        $internet = blRecurring($this, ['label' => 'Internet', 'categoryId' => blCat('telecom')->public_id, 'amount' => '25 000', 'day' => 5]);
        app(PayBill::class)->handle($internet->public_id, '2026-12', $this->safe->public_id, '', $this->manager->id);
        app(ArchiveRecurring::class)->handle($rent->public_id);
        app(ArchiveRecurring::class)->handle($internet->public_id);

        expect(app(Bills::class)->month(CarbonImmutable::parse('2026-12-01'))->map(fn (Bill $b): string => $b->recurring->label)->all())->toBe(['Internet']);
    });

    it('le gérant voit les échéances de sa salle seulement et paie en un geste', function (): void {
        blRecurring($this);
        blRecurring($this, ['branchId' => $this->fid, 'label' => 'Loyer Fidjrossè', 'accountId' => $this->fidSafe->public_id]);
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->cal);
        $rent = Recurring::query()->where('label', 'Loyer')->firstOrFail();

        Livewire::test(BillsPage::class)
            ->assertSee('Loyer')
            ->assertDontSee('Loyer Fidjrossè')
            ->assertDontSee('Nouvelle dépense qui revient')
            ->call('startPay', $rent->public_id.'@2026-12')
            ->assertSet('payAmount', '80 000')
            ->call('pay')
            ->assertSet('error', '')
            ->assertSee('Payée le');

        expect(blBill($rent, '2026-12')->state)->toBe(Bill::PAID);
    });

    it('la direction crée une dépense qui revient depuis l\'écran', function (): void {
        $this->actingAs($this->owner);
        app(BranchContext::class)->set($this->cal);

        Livewire::test(BillsPage::class)
            ->call('edit', 'new')
            ->set('rLabel', 'Internet')
            ->set('rCategory', blCat('telecom')->public_id)
            ->set('rAmount', '25 000')
            ->set('rDay', '5')
            ->set('rEvery', '1')
            ->call('saveRecurring')
            ->assertSet('editing', '')
            ->assertSee('Enregistrée : Internet.');

        expect(Recurring::query()->where('label', 'Internet')->value('amount_minor'))->toBe(25_000);
    });

    it('le gérant d\'une autre salle ne paie pas l\'échéance de Calavi', function (): void {
        $rent = blRecurring($this);

        expect(fn () => app(PayBill::class)->handle($rent->public_id, '2026-12', $this->fidSafe->public_id, '', $this->other->id))
            ->toThrow(FinanceRefused::class);
    });
});
