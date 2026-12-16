<?php

declare(strict_types=1);

namespace App\Modules\Finance\Livewire;

use App\Modules\Finance\Actions\ArchiveRecurring;
use App\Modules\Finance\Actions\PayBill;
use App\Modules\Finance\Actions\SaveRecurring;
use App\Modules\Finance\Actions\SkipBill;
use App\Modules\Finance\Data\Bill;
use App\Modules\Finance\Data\RecurringInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\CategoryFlow;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Finance\Models\Recurring;
use App\Modules\Finance\Queries\ApprovalRules;
use App\Modules\Finance\Queries\Bills;
use App\Modules\Finance\Support\Amounts;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * Trésorerie › À payer : les échéances du mois des dépenses qui reviennent (loyer, électricité,
 * internet, salaires), à payer en un geste ou à sauter ; et, pour la direction, la liste de ces
 * dépenses à créer, modifier ou arrêter. Rien ne part tout seul.
 */
#[Layout('layouts::admin')]
final class BillsPage extends Component
{
    #[Url(as: 'mois')]
    public string $month = '';

    /** L'échéance qu'on paie ou qu'on saute (« public_id@AAAA-MM »), et ce qu'on y tape. */
    public string $paying = '';

    public string $skipping = '';

    public string $payAmount = '';

    public string $payAccount = '';

    public string $note = '';

    /** La dépense qui revient qu'on crée (« new ») ou modifie (public_id). */
    public string $editing = '';

    public string $rLabel = '';

    public string $rPayee = '';

    public string $rCategory = '';

    public string $rAmount = '';

    public bool $rVariable = false;

    public string $rDay = '1';

    public string $rEvery = '1';

    public string $rStarts = '';

    public string $rEnds = '';

    public string $rAccount = '';

    public string $rBranch = '';

    public bool $rSplit = false;

    /** @var array<int|string, string> salle => pourcentage tapé */
    public array $rShares = [];

    public bool $showStopped = false;

    public string $notice = '';

    public string $error = '';

    public string $errorField = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('finance.view'), 403);
    }

    public function startPay(string $key): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        [$id] = $this->split($key);
        $recurring = Recurring::query()->with('account')->where('public_id', $id)->firstOrFail();
        $this->reset('skipping', 'note', 'error', 'errorField');
        $this->paying = $key;
        $this->payAmount = $recurring->variable ? '' : $this->plain($recurring->amount());
        $this->payAccount = $recurring->account !== null && ! $recurring->account->isArchived() ? $recurring->account->public_id : '';
    }

    public function pay(PayBill $pay): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        [$id, $month] = $this->split($this->paying);
        $me = $this->actorId();
        abort_if($me === null, 403);
        try {
            $done = $pay->handle($id, $month, $this->payAccount, $this->payAmount, $me, Gate::allows('finance.configure'), $this->note);
        } catch (FinanceRefused $e) {
            $this->fail($e, 'pay');

            return;
        }
        $this->reset('paying', 'payAmount', 'payAccount', 'note', 'error', 'errorField');
        $this->notice = $done instanceof ExpenseRequest
            ? Translate::text('finance::finance.approvals.sent_'.$done->level->value)
            : Translate::text('finance::finance.bills.paid_done', ['amount' => $done->amount()->format(app()->getLocale())]);
    }

    public function startSkip(string $key): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        $this->reset('paying', 'note', 'error', 'errorField');
        $this->skipping = $key;
    }

    public function skip(SkipBill $skip): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        [$id, $month] = $this->split($this->skipping);
        try {
            $skip->handle($id, $month, $this->actorId(), $this->note);
        } catch (FinanceRefused $e) {
            $this->fail($e, 'pay');

            return;
        }
        $this->reset('skipping', 'note', 'error', 'errorField');
        $this->notice = Translate::text('finance::finance.bills.skipped_done');
    }

    public function unskip(string $key, SkipBill $skip): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        [$id, $month] = $this->split($key);
        $skip->handle($id, $month, $this->actorId(), skip: false);
        $this->notice = Translate::text('finance::finance.bills.unskipped_done');
    }

    public function edit(string $target, BranchContext $context, Branches $branches): void
    {
        abort_unless(Gate::allows('finance.configure'), 403);
        $this->reset('rLabel', 'rPayee', 'rCategory', 'rAmount', 'rVariable', 'rDay', 'rEvery', 'rStarts', 'rEnds', 'rAccount', 'rBranch', 'rSplit', 'rShares', 'error', 'errorField');
        $this->editing = $target;
        $this->rBranch = (string) ($context->id() ?? array_key_first($branches->names()) ?? '');
        if ($target === 'new') {
            return;
        }
        $r = Recurring::query()->with(['account', 'category'])->where('public_id', $target)->firstOrFail();
        $this->rLabel = $r->label;
        $this->rPayee = $r->payee ?? '';
        $this->rCategory = $r->category->public_id ?? '';
        $this->rAmount = $this->plain($r->amount());
        $this->rVariable = $r->variable;
        $this->rDay = (string) $r->day;
        $this->rEvery = (string) $r->every_months;
        $this->rStarts = $r->starts_on->format('Y-m');
        $this->rEnds = $r->ends_on?->format('Y-m') ?? '';
        $this->rAccount = $r->account->public_id ?? '';
        $this->rBranch = (string) $r->branch_id;
        if ($r->shares !== null && count($r->shares) > 1) {
            $this->rSplit = true;
            foreach ($r->shares as $b => $p) {
                $this->rShares[(string) $b] = (string) $p;
            }
        }
    }

    public function toggleSplit(Branches $branches): void
    {
        $this->rSplit = ! $this->rSplit;
        if ($this->rSplit && $this->rShares === []) {
            $ids = array_keys($branches->names());
            $share = intdiv(100, max(1, count($ids)));
            foreach ($ids as $i => $id) {
                $this->rShares[(string) $id] = (string) ($i === 0 ? 100 - $share * (count($ids) - 1) : $share);
            }
        }
    }

    public function saveRecurring(SaveRecurring $save): void
    {
        abort_unless(Gate::allows('finance.configure'), 403);
        $shares = [];
        if ($this->rSplit) {
            foreach ($this->rShares as $b => $p) {
                if (ctype_digit((string) $b) && ctype_digit(trim($p)) && (int) $p > 0) {
                    $shares[(int) $b] = (int) $p;
                }
            }
        }
        try {
            $r = $save->handle(new RecurringInput(
                branchId: ctype_digit($this->rBranch) ? (int) $this->rBranch : 0,
                categoryId: $this->rCategory,
                label: $this->rLabel,
                amount: $this->rAmount,
                day: ctype_digit($this->rDay) ? (int) $this->rDay : 0,
                everyMonths: ctype_digit($this->rEvery) ? (int) $this->rEvery : 0,
                startsOn: $this->rStarts,
                endsOn: $this->rEnds,
                accountId: $this->rAccount,
                payee: $this->rPayee,
                variable: $this->rVariable,
                shares: $shares,
                by: $this->actorId(),
            ), $this->editing === 'new' ? null : $this->editing);
        } catch (FinanceRefused $e) {
            $this->fail($e, $e->field === '' ? 'recurring' : $e->field);

            return;
        }
        $this->reset('editing', 'error', 'errorField');
        $this->notice = Translate::text('finance::finance.bills.saved', ['name' => $r->label]);
    }

    public function stop(string $publicId, bool $stop, ArchiveRecurring $archive): void
    {
        abort_unless(Gate::allows('finance.configure'), 403);
        $r = $archive->handle($publicId, $stop);
        $this->reset('editing');
        $this->notice = Translate::text('finance::finance.bills.'.($stop ? 'stopped' : 'restarted'), ['name' => $r->label]);
    }

    public function render(BranchContext $context, Branches $branches, Bills $bills, Settings $settings, ApprovalRules $approvals, StaffDirectory $staff): View
    {
        $direction = Gate::allows('finance.configure');
        $names = $branches->names();
        $tz = (string) ($context->id() !== null ? ($branches->timezone($context->id()) ?? $settings->get('organization.timezone')) : $settings->get('organization.timezone'));
        $today = CarbonImmutable::now($tz);
        $month = $this->monthStart($today);
        $list = $bills->month($month);
        $currency = (string) $settings->get('organization.currency');
        $left = 0;
        $paid = 0;
        foreach ($list as $b) {
            if ($b->open()) {
                $left += $b->recurring->amount_minor;
            } elseif ($b->state === Bill::PAID && $b->expense !== null) {
                $paid += $b->expense->amount_minor;
            }
        }
        // Le dernier montant payé, pour les montants variables.
        $last = [];
        foreach (Expense::query()->whereIn('recurring_id', $list->map(fn (Bill $b): int => $b->recurring->id)->all())->whereDoesntHave('cancellation')->orderBy('recurring_month')->get() as $e) {
            $last[(int) $e->recurring_id] = $e->amount();
        }

        // Ce qui se passera si on paie celle qu'on a ouverte : payer tout de suite, ou demander d'abord.
        $step = 'free';
        $payAccounts = new Collection;
        if ($this->paying !== '') {
            [$id] = $this->split($this->paying);
            $open = $list->first(fn (Bill $b): bool => $b->key() === $this->paying);
            if ($open !== null) {
                try {
                    $typed = Amounts::parse($this->payAmount === '' ? $this->plain($open->recurring->amount()) : $this->payAmount, $open->recurring->currency, 'amount');
                    $step = $approvals->decide($open->recurring->branch_id, $open->recurring->category, $typed)->step(Gate::allows('finance.approve'), $direction);
                } catch (FinanceRefused) {
                    $step = 'free';
                }
                $payAccounts = $this->accounts($open->recurring->branch_id, $direction);
            }
        }

        $recurrings = $direction
            ? Recurring::query()->with(['account', 'category.parent'])->when(! $this->showStopped, fn ($q) => $q->whereNull('archived_at'))->orderBy('day')->orderBy('id')->get()
            : new Collection;
        $formBranch = ctype_digit($this->rBranch) ? (int) $this->rBranch : ($context->id() ?? 0);

        return view('finance::livewire.bills', [
            'bills' => $list,
            'left' => Money::of($left, $currency),
            'paidTotal' => Money::of($paid, $currency),
            'last' => $last,
            'step' => $step,
            'payAccounts' => $payAccounts,
            'direction' => $direction,
            'canPay' => Gate::allows('finance.spend'),
            'branches' => $names,
            'consolidated' => $context->id() === null,
            'monthStart' => $month,
            'prevMonth' => $month->subMonth()->format('Y-m'),
            'nextMonth' => $month->addMonth()->format('Y-m'),
            'today' => $today,
            'recurrings' => $recurrings,
            'stoppedCount' => $direction ? Recurring::query()->whereNotNull('archived_at')->count() : 0,
            'categories' => $direction && $this->editing !== '' ? Category::query()->open()->with('parent')->where('flow', CategoryFlow::Out)->whereNotNull('parent_id')->orderBy('parent_id')->orderBy('position')->get() : new Collection,
            'formAccounts' => $direction && $this->editing !== '' && $formBranch > 0 ? $this->accounts($formBranch, true) : new Collection,
            'people' => $staff->names(array_values(array_unique(array_filter($list->map(fn (Bill $b): ?int => $b->expense->created_by ?? $b->request->created_by ?? $b->skip->created_by ?? null)->all(), fn ($id): bool => is_int($id))))),
            'locale' => app()->getLocale(),
        ])->title(Translate::text('finance::finance.bills.title'));
    }

    /**
     * Les comptes avec lesquels on paie dans cette salle.
     *
     * @return Collection<int, Account>
     */
    private function accounts(int $branchId, bool $direction): Collection
    {
        $me = $this->actorId();

        return Account::query()->withoutGlobalScope('branch')->whereNull('archived_at')->where('unsorted', false)
            ->where(fn ($q) => $q->where('branch_id', $branchId)->orWhere(fn ($c) => $c->whereNull('branch_id')->when(! $direction, fn ($w) => $w->where('managers_see', true))))
            ->where(fn ($q) => $q->where('kind', '!=', AccountKind::Hand)->orWhere('holder_id', $me))
            ->orderByRaw("kind = 'hand' DESC")->orderByRaw('branch_id IS NULL')->orderBy('id')->get();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function split(string $key): array
    {
        $parts = explode('@', $key, 2);
        abort_unless(count($parts) === 2, 404);

        return [$parts[0], $parts[1]];
    }

    private function plain(Money $money): string
    {
        return number_format(abs($money->amountMinor) / (10 ** $money->currency->minorDigits), $money->currency->minorDigits, ',', ' ');
    }

    private function monthStart(CarbonImmutable $today): CarbonImmutable
    {
        try {
            $m = $this->month !== '' ? CarbonImmutable::createFromFormat('!Y-m', $this->month, $today->timezone) : null;
        } catch (Throwable) {
            $m = null;
        }

        return $m instanceof CarbonImmutable ? $m->startOfMonth() : $today->startOfMonth();
    }

    private function fail(FinanceRefused $e, string $field): void
    {
        $this->error = $e->getMessage();
        $this->errorField = $field;
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
