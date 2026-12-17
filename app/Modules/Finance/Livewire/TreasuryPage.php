<?php

declare(strict_types=1);

namespace App\Modules\Finance\Livewire;

use App\Modules\Finance\Actions\CancelTransfer;
use App\Modules\Finance\Actions\ConfirmTransfer;
use App\Modules\Finance\Actions\CountSafe;
use App\Modules\Finance\Actions\ReadStatement;
use App\Modules\Finance\Actions\SortEntry;
use App\Modules\Finance\Actions\ToggleEntryCheck;
use App\Modules\Finance\Actions\TransferMoney;
use App\Modules\Finance\Data\TransferInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\SafeCount;
use App\Modules\Finance\Models\Statement;
use App\Modules\Finance\Models\Transfer;
use App\Modules\Finance\Queries\AccountBoard;
use App\Modules\Finance\Queries\AccountJournal;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Finance\Queries\FinanceRules;
use App\Modules\Finance\Queries\HeldCash;
use App\Modules\Finance\Queries\Transfers;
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

/**
 * Trésorerie › Comptes : où se trouve l'argent (coffres, numéros Mobile Money, banque, services en
 * ligne), le solde de chaque compte et son journal. Le gérant voit sa salle et les comptes communs
 * qui lui sont ouverts ; la direction voit tout et range ce qui attend dans « À ranger ».
 */
#[Layout('layouts::admin')]
final class TreasuryPage extends Component
{
    #[Url(as: 'compte')]
    public string $account = '';

    /** La ligne d'« À ranger » en cours de rangement, et le compte choisi. */
    public ?int $sorting = null;

    public string $sortTarget = '';

    public string $notice = '';

    /** Le formulaire ouvert sous l'en-tête du compte : '' , 'move' (dépôt, virement) ou 'count' (coffre). */
    public string $panel = '';

    public string $moveTo = '';

    public string $moveAmount = '';

    public string $moveFee = '';

    public bool $moveTransit = false;

    public string $moveNote = '';

    public string $countAmount = '';

    public string $countNote = '';

    public string $statementAmount = '';

    public string $statementNote = '';

    public string $error = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('finance.view'), 403);
    }

    public function pickAccount(string $publicId): void
    {
        $this->account = $publicId;
        $this->reset('sorting', 'sortTarget', 'notice', 'error');
        $this->closePanel();
    }

    /** Déposer l'« en main », ou faire un virement depuis le compte affiché. */
    public function openMove(): void
    {
        abort_unless(Gate::allows('finance.move'), 403);
        $this->closePanel();
        $this->panel = 'move';
    }

    public function openCount(): void
    {
        abort_unless(Gate::allows('finance.move'), 403);
        $this->closePanel();
        $this->panel = 'count';
    }

    public function openStatement(): void
    {
        abort_unless(Gate::allows('finance.move'), 403);
        $this->closePanel();
        $this->panel = 'statement';
    }

    /** Note le relevé ; $settle : '' (laisser l'écart), 'fee' (le noter en frais), 'adjust' (l'inscrire). */
    public function saveStatement(string $settle, ReadStatement $read): void
    {
        abort_unless(Gate::allows('finance.move'), 403);
        abort_if($settle === 'adjust' && ! Gate::allows('finance.configure'), 403);
        $this->resetErrorBag();
        try {
            $done = $read->handle($this->account, $this->statementAmount, $settle, $this->statementNote, $this->actorId(), Gate::allows('finance.configure'));
        } catch (FinanceRefused $e) {
            $this->addError('statementAmount', $e->getMessage());

            return;
        }
        $gap = $done->balance_minor - $done->expected_minor;
        $this->notice = match (true) {
            $gap === 0 => Translate::text('finance::finance.statement.done_ok'),
            $settle === 'fee' => Translate::text('finance::finance.statement.done_fee', ['amount' => Money::of(-$gap, $done->currency)->format(app()->getLocale())]),
            $settle === 'adjust' => Translate::text('finance::finance.statement.done_adjust'),
            default => Translate::text('finance::finance.statement.done_gap'),
        };
        $this->closePanel();
    }

    public function toggleCheck(int $entryId, ToggleEntryCheck $toggle, AccountBoard $board, BranchContext $context): void
    {
        abort_unless(Gate::allows('finance.move'), 403);
        $visible = [];
        foreach ($board->groups($context->id(), Gate::allows('finance.configure')) as $group) {
            foreach ($group['accounts'] as $row) {
                $visible[] = $row['account']->id;
            }
        }
        try {
            $toggle->handle($entryId, $visible, $this->actorId());
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();
        }
    }

    public function closePanel(): void
    {
        $this->reset('panel', 'moveTo', 'moveAmount', 'moveFee', 'moveTransit', 'moveNote', 'countAmount', 'countNote', 'statementAmount', 'statementNote', 'error');
        $this->resetErrorBag();
    }

    /** Un montant rapide : « Tout » ou « Le plus ancien ». */
    public function quickAmount(int $amountMinor, string $currency): void
    {
        $this->moveAmount = Money::of($amountMinor, $currency)->toDecimalString();
    }

    public function move(TransferMoney $transfer, AccountBoard $board, BranchContext $context): void
    {
        abort_unless(Gate::allows('finance.move'), 403);
        $from = $board->visible($this->account, $context->id(), Gate::allows('finance.configure'));
        $to = $this->moveTo === '' ? null : $board->visible($this->moveTo, $context->id(), Gate::allows('finance.configure'));
        if ($from === null || $to === null) {
            $this->addError('moveTo', Translate::text('finance::finance.errors.pick_account'));

            return;
        }
        $this->resetErrorBag();
        try {
            $done = $transfer->handle(new TransferInput(
                $from->public_id, $to->public_id, $this->moveAmount, $this->moveFee, $this->moveTransit, $this->moveNote,
                $this->actorId(), Gate::allows('finance.configure'),
            ));
        } catch (FinanceRefused $e) {
            $this->addError(match ($e->field) {
                'to' => 'moveTo',
                'fee' => 'moveFee',
                'amount' => 'moveAmount',
                default => 'move',
            }, $e->getMessage());

            return;
        }
        $this->notice = Translate::text($this->moveTransit ? 'finance::finance.move.done_transit' : 'finance::finance.move.done', [
            'amount' => $done->amount()->format(app()->getLocale()),
            'account' => $to->title(),
        ]);
        $this->closePanel();
    }

    public function count(CountSafe $count): void
    {
        abort_unless(Gate::allows('finance.move'), 403);
        $this->resetErrorBag();
        try {
            $done = $count->handle($this->account, $this->countAmount, $this->countNote, $this->actorId());
        } catch (FinanceRefused $e) {
            $this->addError('countAmount', $e->getMessage());

            return;
        }
        $gap = $done->counted_minor - $done->expected_minor;
        $this->notice = $gap === 0
            ? Translate::text('finance::finance.count.done_ok')
            : Translate::text('finance::finance.count.done_gap', ['gap' => Money::of($gap, $done->currency)->format(app()->getLocale())]);
        $this->closePanel();
    }

    public function arrived(string $transferId, ConfirmTransfer $confirm): void
    {
        abort_unless(Gate::allows('finance.move'), 403);
        $this->guardTransfer($transferId);
        try {
            $confirm->handle($transferId, $this->actorId());
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('finance::finance.transit.arrived_done');
    }

    public function cancelTransfer(string $transferId, CancelTransfer $cancel): void
    {
        abort_unless(Gate::allows('finance.move'), 403);
        $this->guardTransfer($transferId);
        try {
            $cancel->handle($transferId, $this->actorId(), Gate::allows('finance.configure'));
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('finance::finance.transit.cancelled');
    }

    public function startSort(int $entryId): void
    {
        abort_unless(Gate::allows('finance.configure'), 403);
        $this->sorting = $entryId;
        $this->sortTarget = '';
        $this->reset('error');
    }

    public function cancelSort(): void
    {
        $this->reset('sorting', 'sortTarget', 'error');
    }

    public function sort(SortEntry $sort): void
    {
        abort_unless(Gate::allows('finance.configure'), 403);
        if ($this->sorting === null || $this->sortTarget === '') {
            $this->error = Translate::text('finance::finance.errors.pick_account');

            return;
        }
        try {
            $entry = $sort->handle($this->sorting, $this->sortTarget, $this->actorId());
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('finance::finance.journal.sorted', ['account' => $entry->account->title()]);
        $this->reset('sorting', 'sortTarget', 'error');
    }

    public function render(
        AccountBoard $board, AccountJournal $journal, BranchContext $context, Branches $branches, Settings $settings,
        Transfers $transfers, HeldCash $held, FinanceRules $rules, Balances $balances, StaffDirectory $staff,
    ): View {
        $direction = Gate::allows('finance.configure');
        $branchId = $context->id();
        $groups = $board->groups($branchId, $direction);
        $flat = array_merge(...array_map(fn (array $g): array => $g['accounts'], $groups ?: [['accounts' => []]]));

        $current = null;
        foreach ($flat as $row) {
            if ($row['account']->public_id === $this->account) {
                $current = $row;
            }
        }
        $current ??= $flat[0] ?? null;
        $currency = (string) $settings->get('organization.currency');
        $total = Money::zero($currency);
        foreach ($flat as $row) {
            if ($row['balance']->currency->code === $currency) {
                $total = $total->plus($row['balance']);
            }
        }

        $sortChoices = [];
        $sortEntry = null;
        if ($this->sorting !== null && $current !== null && $current['account']->unsorted && $direction) {
            $sortEntry = LedgerEntry::query()->where('account_id', $current['account']->id)->find($this->sorting);
            if ($sortEntry !== null) {
                $sortChoices = Account::query()->regular()->whereNull('archived_at')
                    ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $sortEntry->branch_id))
                    ->orderBy('id')->get();
            }
        }

        $zonesFor = fn (?int $id): string => ($id !== null ? $branches->timezone($id) : null) ?? (string) $settings->get('organization.timezone');
        $canMove = Gate::allows('finance.move');
        $me = $this->actorId();
        $acc = $current['account'] ?? null;
        // Ce qu'on peut faire depuis le compte affiché : déposer son « en main » (ou celui de quelqu'un
        // pour la direction), faire un virement depuis un compte ordinaire, compter un coffre.
        $mayMove = $canMove && $acc !== null && ! $acc->unsorted && ! $acc->isArchived()
            && ($acc->kind !== AccountKind::Hand || $direction || $acc->holder_id === $me);
        $mayCount = $canMove && $acc !== null && $acc->kind === AccountKind::Safe && ! $acc->isArchived();
        $mayRead = $canMove && $acc !== null && ! $acc->unsorted && ! $acc->isArchived() && ! in_array($acc->kind, [AccountKind::Safe, AccountKind::Hand], true);
        $mayTick = $canMove && $acc !== null && ! $acc->unsorted && $acc->kind !== AccountKind::Hand;
        $lastStatement = $acc !== null && ! in_array($acc->kind, [AccountKind::Safe, AccountKind::Hand], true)
            ? Statement::query()->where('account_id', $acc->id)->latest('id')->first() : null;
        $statementGap = null;
        if ($this->panel === 'statement' && $mayRead && $current !== null && trim($this->statementAmount) !== '') {
            try {
                $statementGap = Amounts::parse($this->statementAmount, $acc->currency, 'statement', negative: true)->minus($current['balance']);
            } catch (FinanceRefused) {
                $statementGap = null;
            }
        }

        $destinations = new Collection;
        $moveWarning = null;
        if ($this->panel === 'move' && $mayMove && $current !== null) {
            $acc = $current['account'];
            $destinations = Account::query()->regular()->visibleIn($context->id(), $direction)->whereNull('archived_at')
                ->where('id', '!=', $acc->id)->where('currency', $acc->currency)
                ->when($acc->branch_id !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $acc->branch_id)))
                ->orderByRaw('branch_id IS NULL')->orderBy('id')->get();
            $moveWarning = $this->overdraw($current['balance']);
        }

        $batches = $acc !== null && $acc->kind === AccountKind::Hand ? $held->batches($acc) : [];
        $heldAge = $acc !== null && $acc->kind === AccountKind::Hand
            ? $held->days($acc, $zonesFor($acc->branch_id), CarbonImmutable::now()) : null;
        $heldDays = $acc !== null && $acc->kind === AccountKind::Hand && $acc->branch_id !== null ? $rules->heldDays($acc->branch_id) : 0;
        $lastCount = $acc !== null && $acc->kind === AccountKind::Safe
            ? SafeCount::query()->where('account_id', $acc->id)->latest('id')->first() : null;
        $countGap = null;
        if ($this->panel === 'count' && $mayCount && $current !== null && trim($this->countAmount) !== '') {
            try {
                $countGap = Amounts::parse($this->countAmount, $acc->currency, 'counted')->minus($current['balance']);
            } catch (FinanceRefused) {
                $countGap = null;
            }
        }

        // Les virements partis et pas encore arrivés, sur les comptes que l'on voit.
        $visibleIds = array_map(fn (array $r): int => $r['account']->id, $flat);
        $transit = $transfers->inTransit($visibleIds);
        $now = CarbonImmutable::now();
        $transitRows = $transit->map(fn (Transfer $t): array => [
            'transfer' => $t,
            'cancellable' => ($direction || $t->created_by === $me) && $transfers->cancellable($t, $now),
        ])->all();
        $people = $staff->names(array_values(array_unique(array_filter([
            ...$transit->pluck('created_by')->all(),
            $lastCount?->created_by,
            $lastStatement?->created_by,
        ], fn ($id): bool => is_int($id)))));

        // Chaque ligne s'affiche à l'heure de la salle d'où elle vient.
        $tz = (string) $settings->get('organization.timezone');
        $zones = [];
        foreach (array_keys($branches->names()) as $id) {
            $zones[$id] = $branches->timezone($id) ?? $tz;
        }

        $journalData = $current !== null ? $journal->of($current['account']) : null;
        $checked = $journalData !== null && $mayTick
            ? $journal->checked(array_map(fn (array $r): int => $r['entry']->id, $journalData['rows']))
            : [];

        return view('finance::livewire.treasury', [
            'groups' => $groups,
            'current' => $current,
            'journal' => $journalData,
            'checked' => $checked,
            'total' => $total,
            'locale' => app()->getLocale(),
            'direction' => $direction,
            'branchName' => $branchId !== null ? ($branches->names([$branchId])[$branchId] ?? '') : null,
            'unsortedCount' => count(array_filter($flat, fn (array $r): bool => $r['account']->unsorted)),
            'sortEntry' => $sortEntry,
            'sortChoices' => $sortChoices,
            'tz' => $tz,
            'zones' => $zones,
            'branchNames' => $branches->names(),
            'mayMove' => $mayMove,
            'mayCount' => $mayCount,
            'mayRead' => $mayRead,
            'mayTick' => $mayTick,
            'lastStatement' => $lastStatement,
            'statementGap' => $statementGap,
            'destinations' => $destinations,
            'moveWarning' => $moveWarning,
            'batches' => $batches,
            'heldDays' => $heldDays,
            'heldAge' => $heldAge,
            'lastCount' => $lastCount,
            'countGap' => $countGap,
            'transit' => $transitRows,
            'people' => $people,
            'now' => $now,
        ])->title(Translate::text('finance::finance.title'));
    }

    /** Le montant tapé dépasse le solde du compte de départ : on prévient, on ne bloque pas. */
    private function overdraw(Money $balance): ?Money
    {
        try {
            $amount = Amounts::parse($this->moveAmount, $balance->currency->code, 'amount')
                ->plus(Amounts::parse($this->moveFee, $balance->currency->code, 'fee'));
        } catch (FinanceRefused) {
            return null;
        }
        $after = $balance->minus($amount);

        return $after->isNegative() ? $after : null;
    }

    /** Un virement qu'on ne voit pas (autre salle) ne se touche pas. */
    private function guardTransfer(string $transferId): void
    {
        $transfer = Transfer::query()->where('public_id', $transferId)->first();
        abort_if($transfer === null, 404);
        $direction = Gate::allows('finance.configure');
        $context = app(BranchContext::class)->id();
        $seen = Account::query()->visibleIn($context, $direction)->whereIn('id', [$transfer->from_account_id, $transfer->to_account_id])->exists();
        abort_unless($seen, 403);
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
