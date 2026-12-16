<?php

declare(strict_types=1);

namespace App\Modules\Finance\Livewire;

use App\Modules\Finance\Actions\AskExpense;
use App\Modules\Finance\Actions\AttachExpenseReceipt;
use App\Modules\Finance\Actions\CancelExpense;
use App\Modules\Finance\Actions\CorrectExpense;
use App\Modules\Finance\Actions\PayExpenseRequest;
use App\Modules\Finance\Actions\ProposeCategory;
use App\Modules\Finance\Actions\RecordExpense;
use App\Modules\Finance\Actions\WithdrawExpenseRequest;
use App\Modules\Finance\Data\ApprovalDecision;
use App\Modules\Finance\Data\CorrectionInput;
use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\CategoryFlow;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Finance\Queries\ApprovalRules;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Finance\Queries\Expenses;
use App\Modules\Finance\Queries\FinanceRules;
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
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Trésorerie › Dépenses : noter une dépense (ou une autre entrée, un apport, un prélèvement) en une
 * fois, puis la liste du mois de la salle, sorties de caisse comprises. Rien n'est bloqué : un solde
 * qui passe sous zéro ou un justificatif manquant sont signalés.
 */
#[Layout('layouts::admin')]
final class ExpensesPage extends Component
{
    use WithFileUploads;

    public string $kind = 'expense';

    public string $amount = '';

    /** today, yesterday ou other (alors $dateOther). */
    public string $day = 'today';

    public string $dateOther = '';

    public string $account = '';

    public string $category = '';

    public string $payee = '';

    public string $label = '';

    public string $note = '';

    public ?TemporaryUploadedFile $photo = null;

    public bool $split = false;

    /** @var array<int|string, string> salle => pourcentage tapé */
    public array $shares = [];

    /** La salle de la dépense quand on regarde toutes les salles (direction). */
    public string $branch = '';

    public bool $proposing = false;

    public string $proposeGroup = '';

    public string $proposeName = '';

    #[Url(as: 'mois')]
    public string $month = '';

    #[Url(as: 'voir')]
    public string $filter = 'all';

    /** La dépense dont on joint le justificatif, et la photo envoyée. */
    public string $attaching = '';

    public ?TemporaryUploadedFile $attachPhoto = null;

    /** La demande accordée qu'on paie, et le compte choisi. */
    public string $paying = '';

    public string $payAccount = '';

    /** La dépense en cours de correction, et ce qui change. */
    public string $correcting = '';

    public string $cWhat = 'account';

    public string $cAccount = '';

    public string $cCategory = '';

    public string $cAmount = '';

    public string $cDate = '';

    public string $cReason = '';

    public string $notice = '';

    public string $error = '';

    public string $errorField = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('finance.view'), 403);
    }

    public function pickKind(string $kind): void
    {
        $picked = ExpenseKind::tryFrom($kind);
        abort_if($picked === null || ($picked->ownerOnly() && ! Gate::allows('finance.configure')), 404);
        $this->kind = $picked->value;
        $this->reset('category', 'split', 'shares', 'proposing', 'error', 'errorField');
    }

    public function pickDay(string $day): void
    {
        abort_unless(in_array($day, ['today', 'yesterday', 'other'], true), 404);
        $this->day = $day;
    }

    public function dropPhoto(): void
    {
        $this->photo = null;
    }

    public function toggleSplit(Branches $branches): void
    {
        $this->split = ! $this->split;
        if ($this->split && $this->shares === []) {
            $ids = array_keys($branches->names());
            $share = intdiv(100, max(1, count($ids)));
            foreach ($ids as $i => $id) {
                $this->shares[(string) $id] = (string) ($i === 0 ? 100 - $share * (count($ids) - 1) : $share);
            }
        }
    }

    public function propose(ProposeCategory $propose): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        $flow = ExpenseKind::from($this->kind)->flow() ?? CategoryFlow::Out;
        try {
            $made = $propose->handle($flow, $this->proposeGroup, $this->proposeName, $this->actorId());
        } catch (FinanceRefused $e) {
            $this->fail($e, 'propose');

            return;
        }
        $this->category = $made->public_id;
        $this->reset('proposing', 'proposeGroup', 'proposeName', 'error', 'errorField');
        $this->notice = Translate::text('finance::finance.expenses.proposed', ['name' => $made->title()]);
    }

    public function save(RecordExpense $record, AskExpense $ask, ApprovalRules $approvals, BranchContext $context, Branches $branches): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        $this->validate(['photo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:12288']]);
        $branchId = $this->branchId($context, $branches);
        if ($branchId === null) {
            $this->fail(FinanceRefused::because('branch', 'branch'), 'branch');

            return;
        }
        $kind = ExpenseKind::from($this->kind);
        try {
            $photo = $this->photo?->get();
            $input = new ExpenseInput(
                kind: $kind,
                branchId: $branchId,
                accountId: $this->account,
                amount: $this->amount,
                date: $this->date($branchId, $branches),
                categoryId: $this->category,
                label: $this->label,
                payee: $this->payee,
                note: $this->note,
                photo: is_string($photo) ? $photo : null,
                shares: $this->split ? $this->typedShares() : [],
                by: $this->actorId(),
                direction: Gate::allows('finance.configure'),
            );
            if ($this->step($approvals, $branchId) === 'before') {
                $request = $ask->handle($input);
                $this->notice = Translate::text('finance::finance.approvals.sent_'.$request->level->value);
            } else {
                $expense = $record->handle($input);
                $this->notice = Translate::text('finance::finance.expenses.saved_'.$kind->value, ['amount' => $expense->amount()->format(app()->getLocale())]);
            }
        } catch (FinanceRefused $e) {
            $this->fail($e, $e->field);

            return;
        }
        $this->reset('amount', 'day', 'dateOther', 'category', 'payee', 'label', 'note', 'photo', 'split', 'shares', 'error', 'errorField');
    }

    public function cancelExpense(string $publicId, CancelExpense $cancel): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        try {
            $cancel->handle($publicId, $this->actorId(), Gate::allows('finance.configure'));
        } catch (FinanceRefused $e) {
            $this->fail($e, 'list');

            return;
        }
        $this->notice = Translate::text('finance::finance.expenses.cancelled');
    }

    public function startCorrect(string $publicId): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        $expense = Expense::query()->with(['account', 'category'])->where('public_id', $publicId)->firstOrFail();
        $this->reset('cWhat', 'cReason', 'error', 'errorField', 'paying', 'attaching');
        $this->correcting = $publicId;
        $this->cAccount = $expense->account->public_id ?? '';
        $this->cCategory = $expense->category->public_id ?? '';
        $this->cAmount = number_format($expense->amount_minor / (10 ** $expense->amount()->currency->minorDigits), $expense->amount()->currency->minorDigits, ',', ' ');
        $this->cDate = $expense->occurred_on->format('Y-m-d');
    }

    public function correct(CorrectExpense $correct): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        try {
            $correct->handle($this->correcting, new CorrectionInput(
                reason: $this->cReason,
                by: $this->actorId(),
                direction: Gate::allows('finance.configure'),
                accountId: $this->cWhat === 'account' ? $this->cAccount : null,
                categoryId: $this->cWhat === 'category' ? $this->cCategory : null,
                amount: $this->cWhat === 'amount' ? $this->cAmount : null,
                date: $this->cWhat === 'date' ? $this->cDate : null,
            ));
        } catch (FinanceRefused $e) {
            $this->fail($e, $e->field === '' ? 'correct' : 'c_'.$e->field);

            return;
        }
        $this->reset('correcting', 'cWhat', 'cAccount', 'cCategory', 'cAmount', 'cDate', 'cReason', 'error', 'errorField');
        $this->notice = Translate::text('finance::finance.correct.done');
    }

    public function startAttach(string $publicId): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        $this->attaching = $publicId;
        $this->attachPhoto = null;
    }

    /** La photo choisie part tout de suite avec la dépense. */
    public function updatedAttachPhoto(AttachExpenseReceipt $attach): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        $this->validate(['attachPhoto' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:12288']]);
        $photo = $this->attachPhoto?->get();
        try {
            $attach->handle($this->attaching, is_string($photo) ? $photo : '');
        } catch (FinanceRefused $e) {
            $this->fail($e, 'list');

            return;
        }
        $this->reset('attaching', 'attachPhoto');
        $this->notice = Translate::text('finance::finance.expenses.receipt_added');
    }

    public function startPay(string $publicId): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        $request = ExpenseRequest::query()->with('account')->where('public_id', $publicId)->first();
        abort_if($request === null, 404);
        $this->paying = $publicId;
        $this->payAccount = $request->account !== null && ! $request->account->isArchived() ? $request->account->public_id : '';
        $this->reset('error', 'errorField');
    }

    public function pay(PayExpenseRequest $pay): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        $me = $this->actorId();
        abort_if($me === null, 403);
        try {
            $expense = $pay->handle($this->paying, $this->payAccount, $me, Gate::allows('finance.configure'));
        } catch (FinanceRefused $e) {
            $this->fail($e, 'list');

            return;
        }
        $this->reset('paying', 'payAccount', 'error', 'errorField');
        $this->notice = Translate::text('finance::finance.expenses.saved_expense', ['amount' => $expense->amount()->format(app()->getLocale())]);
    }

    public function withdraw(string $publicId, WithdrawExpenseRequest $withdraw): void
    {
        abort_unless(Gate::allows('finance.spend'), 403);
        $me = $this->actorId();
        abort_if($me === null, 403);
        try {
            $withdraw->handle($publicId, $me);
        } catch (FinanceRefused $e) {
            $this->fail($e, 'list');

            return;
        }
        $this->notice = Translate::text('finance::finance.approvals.withdrawn');
    }

    /** Une réponse donnée dans « À accorder » : la liste se redessine. */
    #[On('finance-approval-answered')]
    public function refreshAfterAnswer(): void {}

    public function render(BranchContext $context, Branches $branches, Settings $settings, Balances $balances, FinanceRules $rules, Expenses $expenses, StaffDirectory $staff, ApprovalRules $approvals): View
    {
        $direction = Gate::allows('finance.configure');
        $canSpend = Gate::allows('finance.spend');
        $names = $branches->names();
        $branchId = $this->branchId($context, $branches);
        $kind = ExpenseKind::tryFrom($this->kind) ?? ExpenseKind::Expense;
        $me = $this->actorId();
        $locale = app()->getLocale();
        $tz = $branchId !== null ? ($branches->timezone($branchId) ?? (string) $settings->get('organization.timezone')) : (string) $settings->get('organization.timezone');
        $today = CarbonImmutable::now($tz);

        // Les comptes avec lesquels on paie dans cette salle : les siens, les communs ouverts, son « en main ».
        $accounts = new Collection;
        $sums = [];
        if ($branchId !== null) {
            $accounts = Account::query()->whereNull('archived_at')->where('unsorted', false)
                ->where(fn ($q) => $q->where('branch_id', $branchId)->orWhere(fn ($c) => $c->whereNull('branch_id')->when(! $direction, fn ($w) => $w->where('managers_see', true))))
                ->where(fn ($q) => $q->where('kind', '!=', AccountKind::Hand)->orWhere('holder_id', $me)->when($direction, fn ($w) => $w->orWhere('kind', AccountKind::Hand)))
                ->orderByRaw("kind = 'hand' DESC")->orderByRaw('branch_id IS NULL')->orderBy('id')->get();
            $sums = $balances->many($accounts->map(fn (Account $a): int => $a->id)->values()->all());
            $accounts = $accounts->filter(fn (Account $a): bool => $a->kind !== AccountKind::Hand || ($sums[$a->id] ?? 0) !== 0 || $a->holder_id === $me)->values();
        }

        $groups = [];
        $flow = $kind->flow();
        if ($flow !== null) {
            $all = Category::query()->open()->where('flow', $flow)->orderBy('position')->get();
            foreach ($all->whereNull('parent_id') as $group) {
                $items = $all->where('parent_id', $group->id)->values();
                if ($items->isNotEmpty() || $canSpend) {
                    $groups[] = ['group' => $group, 'items' => $items];
                }
            }
        }

        // Ce qu'on signale, sans bloquer.
        $picked = $accounts->first(fn (Account $a): bool => $a->public_id === $this->account);
        $typed = null;
        try {
            $typed = trim($this->amount) === '' ? null : Amounts::parse($this->amount, $picked->currency ?? (string) $settings->get('organization.currency'), 'amount');
        } catch (FinanceRefused) {
            $typed = null;
        }
        $after = null;
        if ($picked !== null && $typed !== null && $kind->sign() < 0) {
            $left = Money::of($sums[$picked->id] ?? 0, $picked->currency)->minus($typed);
            $after = $left->isNegative() ? $left : null;
        }
        $receiptFrom = $branchId !== null ? $rules->receiptFrom($branchId) : $rules->receiptFrom(null);
        $wantsReceipt = $kind === ExpenseKind::Expense && $receiptFrom > 0 && $typed !== null
            && $typed->amountMinor > Money::fromDecimal((string) $receiptFrom, $typed->currency)->amountMinor;
        $splitParts = [];
        $splitTotal = 0;
        if ($this->split) {
            foreach ($this->typedShares() as $id => $percent) {
                $splitTotal += $percent;
                $splitParts[$id] = $typed !== null ? Money::of(intdiv($typed->amountMinor * $percent, 100), $typed->currency) : null;
            }
        }

        // Ce qui va se passer : les paliers d'accord de la salle, pour cette catégorie et ce montant.
        $decision = null;
        $step = 'free';
        $pickedCategory = $this->category !== '' ? Category::query()->where('public_id', $this->category)->first() : null;
        if ($kind === ExpenseKind::Expense && $branchId !== null && $typed !== null && $typed->isPositive()) {
            $decision = $approvals->decide($branchId, $pickedCategory, $typed);
            $step = $this->step($approvals, $branchId, $decision);
        }

        // La liste du mois.
        $month = $this->monthStart($today);
        $requests = ExpenseRequest::query()->with(['account', 'category.parent', 'approval', 'expense'])
            ->whereBetween('created_at', [$month->startOfDay()->utc(), $month->endOfMonth()->endOfDay()->utc()])
            ->orderByDesc('created_at')->get()
            // Une demande payée est devenue une dépense : elle apparaît comme telle.
            ->reject(fn (ExpenseRequest $r): bool => $r->state() === 'paid')
            ->values();
        $rows = Expense::query()->with(['account', 'category.parent', 'cancellation', 'shares', 'approval', 'request.approval', 'correction', 'corrects'])
            ->whereBetween('occurred_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->orderByDesc('occurred_on')->orderByDesc('id')->get();
        // « Sans justificatif » : seulement au-delà du seuil de la salle (0 : jamais demandé).
        $thresholds = [];
        $noReceipt = function (Expense $e) use ($rules, &$thresholds): bool {
            if ($e->kind !== ExpenseKind::Expense || $e->isCancelled() || $e->photo_path !== null || $e->photo_added_at !== null) {
                return false;
            }
            $from = $thresholds[$e->branch_id] ??= $rules->receiptFrom($e->branch_id);

            return $from > 0 && $e->amount_minor > Money::fromDecimal((string) $from, $e->currency)->amountMinor;
        };
        $waiting = fn (Expense $e): bool => $e->awaitsApproval();
        $counts = [
            'all' => $rows->count() + $requests->count(),
            'approval' => $rows->filter($waiting)->count() + $requests->filter(fn (ExpenseRequest $r): bool => in_array($r->state(), ['pending', 'granted'], true))->count(),
            'no_receipt' => $rows->filter($noReceipt)->count(),
            'drawer' => $rows->filter(fn (Expense $e): bool => $e->fromDrawer())->count(),
        ];
        $shown = match ($this->filter) {
            'no_receipt' => $rows->filter($noReceipt),
            'drawer' => $rows->filter(fn (Expense $e): bool => $e->fromDrawer()),
            'approval' => $rows->filter($waiting),
            default => $rows,
        };
        $shownRequests = match ($this->filter) {
            'no_receipt', 'drawer' => $requests->take(0),
            'approval' => $requests->filter(fn (ExpenseRequest $r): bool => in_array($r->state(), ['pending', 'granted'], true))->values(),
            default => $requests,
        };
        $spent = 0;
        foreach ($rows as $e) {
            if ($e->kind === ExpenseKind::Expense && ! $e->isCancelled()) {
                $spent += $e->amount_minor;
            }
        }
        $now = CarbonImmutable::now();

        return view('finance::livewire.expenses', [
            'missing' => $rows->filter($noReceipt)->pluck('id')->all(),
            'direction' => $direction,
            'canSpend' => $canSpend && $branchId !== null,
            'canAttach' => $canSpend,
            'kinds' => array_values(array_filter(ExpenseKind::cases(), fn (ExpenseKind $k): bool => ! $k->ownerOnly() || $direction)),
            'kindNow' => $kind,
            'branches' => $names,
            'branchId' => $branchId,
            'consolidated' => $context->id() === null,
            'accounts' => $accounts,
            'sums' => $sums,
            'groups' => $groups,
            'after' => $after,
            'wantsReceipt' => $wantsReceipt,
            'receiptFrom' => $receiptFrom,
            'splitParts' => $splitParts,
            'splitTotal' => $splitTotal,
            'payees' => $expenses->payees($branchId),
            'photoUrl' => $this->preview($this->photo),
            'today' => $today,
            'monthStart' => $month,
            'prevMonth' => $month->subMonth()->format('Y-m'),
            'nextMonth' => $month->addMonth()->lessThanOrEqualTo($today->startOfMonth()) ? $month->addMonth()->format('Y-m') : null,
            'rows' => $shown->values(),
            'counts' => $counts,
            'spent' => Money::of($spent, (string) $settings->get('organization.currency')),
            'cancellable' => $shown->filter(fn (Expense $e): bool => ($direction || $e->created_by === $me) && $expenses->cancellable($e, $now))->modelKeys(),
            'correctable' => $canSpend ? $shown->filter(fn (Expense $e): bool => ! $e->isCancelled() && ! $e->fromDrawer() && ! $expenses->cancellable($e, $now)
                && ($direction || $e->created_by === $me || Gate::allows('finance.approve')))->modelKeys() : [],
            'correctAccounts' => $this->correcting !== '' ? $this->correctAccounts($direction, $me) : collect(),
            'correctCategories' => $this->correcting !== '' ? Category::query()->open()->with('parent')->whereNotNull('parent_id')->orderBy('position')->get() : collect(),
            'people' => $staff->names(array_values(array_unique(array_filter(array_merge(
                $shown->pluck('created_by')->all(),
                $shown->pluck('correction.created_by')->all(),
                $shown->pluck('approval.decided_by')->all(),
                $shown->pluck('request.approval.decided_by')->all(),
                $shownRequests->pluck('created_by')->all(),
                $shownRequests->pluck('approval.decided_by')->all(),
            ), fn ($id): bool => is_int($id))))),
            'requests' => $shownRequests,
            'decision' => $decision,
            'step' => $step,
            'payAccounts' => $this->paying !== '' ? $this->payAccounts($direction, $me) : collect(),
            'me' => $me,
            'backdate' => FinanceRules::BACKDATE_DAYS,
            'locale' => $locale,
        ])->title(Translate::text('finance::finance.expenses.title'));
    }

    /** free, after ou before, pour la personne connectée, d'après le formulaire. */
    private function step(ApprovalRules $approvals, int $branchId, ?ApprovalDecision $decision = null): string
    {
        if ($decision === null) {
            if (ExpenseKind::tryFrom($this->kind) !== ExpenseKind::Expense) {
                return 'free';
            }
            $category = $this->category !== '' ? Category::query()->where('public_id', $this->category)->first() : null;
            try {
                $amount = Amounts::parse($this->amount, (string) app(Settings::class)->get('organization.currency'), 'amount');
            } catch (FinanceRefused) {
                return 'free';
            }
            $decision = $approvals->decide($branchId, $category, $amount);
        }

        return $decision->step(Gate::allows('finance.approve'), Gate::allows('finance.configure'));
    }

    /**
     * Les comptes avec lesquels on peut payer une demande accordée, dans la salle de la demande.
     *
     * @return Collection<int, Account>
     */
    private function payAccounts(bool $direction, ?int $me): Collection
    {
        $request = ExpenseRequest::query()->where('public_id', $this->paying)->first();
        if ($request === null) {
            return new Collection;
        }

        return Account::query()->whereNull('archived_at')->where('unsorted', false)
            ->where(fn ($q) => $q->where('branch_id', $request->branch_id)->orWhere(fn ($c) => $c->whereNull('branch_id')->when(! $direction, fn ($w) => $w->where('managers_see', true))))
            ->where(fn ($q) => $q->where('kind', '!=', AccountKind::Hand)->orWhere('holder_id', $me))
            ->orderByRaw("kind = 'hand' DESC")->orderByRaw('branch_id IS NULL')->orderBy('id')->get();
    }

    private function fail(FinanceRefused $e, string $field): void
    {
        $this->error = $e->getMessage();
        $this->errorField = $field;
    }

    private function branchId(BranchContext $context, Branches $branches): ?int
    {
        $id = $context->id();
        if ($id !== null) {
            return $id;
        }
        if ($this->branch !== '' && ctype_digit($this->branch) && $branches->exists((int) $this->branch)) {
            return (int) $this->branch;
        }
        $first = array_key_first($branches->names());

        return is_int($first) ? $first : null;
    }

    private function date(int $branchId, Branches $branches): string
    {
        $tz = $branches->timezone($branchId) ?? (string) config('app.timezone');

        return match ($this->day) {
            'yesterday' => CarbonImmutable::now($tz)->subDay()->toDateString(),
            'other' => $this->dateOther,
            default => '',
        };
    }

    /**
     * @return array<int, int>
     */
    private function typedShares(): array
    {
        $out = [];
        foreach ($this->shares as $id => $percent) {
            $p = trim((string) $percent);
            if (ctype_digit((string) $id) && $p !== '' && ctype_digit($p) && (int) $p > 0) {
                $out[(int) $id] = (int) $p;
            }
        }

        return $out;
    }

    private function monthStart(CarbonImmutable $today): CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}$/', $this->month) === 1) {
            try {
                $month = CarbonImmutable::createFromFormat('!Y-m', $this->month, $today->getTimezone());
                if ($month instanceof CarbonImmutable && $month->lessThanOrEqualTo($today)) {
                    return $month->startOfMonth();
                }
            } catch (Throwable) {
            }
        }

        return $today->startOfMonth();
    }

    private function preview(?TemporaryUploadedFile $file): ?string
    {
        try {
            return $file?->temporaryUrl();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Les comptes proposés pour corriger la dépense ouverte : ceux de sa salle et les communs ouverts.
     *
     * @return Collection<int, Account>
     */
    private function correctAccounts(bool $direction, ?int $me): Collection
    {
        $expense = Expense::query()->where('public_id', $this->correcting)->first();
        if ($expense === null) {
            return new Collection;
        }

        return Account::query()->withoutGlobalScope('branch')->whereNull('archived_at')->where('unsorted', false)
            ->where(fn ($q) => $q->where('branch_id', $expense->branch_id)->orWhere(fn ($c) => $c->whereNull('branch_id')->when(! $direction, fn ($w) => $w->where('managers_see', true))))
            ->where(fn ($q) => $q->where('kind', '!=', AccountKind::Hand)->orWhere('holder_id', $me))
            ->orderByRaw('branch_id IS NULL')->orderBy('id')->get();
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
