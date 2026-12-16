<?php

declare(strict_types=1);

namespace App\Modules\Finance\Livewire;

use App\Modules\Finance\Actions\AttachExpenseReceipt;
use App\Modules\Finance\Actions\CancelExpense;
use App\Modules\Finance\Actions\ProposeCategory;
use App\Modules\Finance\Actions\RecordExpense;
use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\CategoryFlow;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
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

    public function save(RecordExpense $record, BranchContext $context, Branches $branches): void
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
            $expense = $record->handle(new ExpenseInput(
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
            ));
        } catch (FinanceRefused $e) {
            $this->fail($e, $e->field);

            return;
        }
        $this->notice = Translate::text('finance::finance.expenses.saved_'.$kind->value, ['amount' => $expense->amount()->format(app()->getLocale())]);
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

    public function render(BranchContext $context, Branches $branches, Settings $settings, Balances $balances, FinanceRules $rules, Expenses $expenses, StaffDirectory $staff): View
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

        // La liste du mois.
        $month = $this->monthStart($today);
        $rows = Expense::query()->with(['account', 'category.parent', 'cancellation', 'shares'])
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
        $counts = [
            'all' => $rows->count(),
            'no_receipt' => $rows->filter($noReceipt)->count(),
            'drawer' => $rows->filter(fn (Expense $e): bool => $e->fromDrawer())->count(),
        ];
        $shown = match ($this->filter) {
            'no_receipt' => $rows->filter($noReceipt),
            'drawer' => $rows->filter(fn (Expense $e): bool => $e->fromDrawer()),
            default => $rows,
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
            'people' => $staff->names(array_values(array_unique(array_filter($shown->pluck('created_by')->all(), fn ($id): bool => is_int($id))))),
            'backdate' => FinanceRules::BACKDATE_DAYS,
            'locale' => $locale,
        ])->title(Translate::text('finance::finance.expenses.title'));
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

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
