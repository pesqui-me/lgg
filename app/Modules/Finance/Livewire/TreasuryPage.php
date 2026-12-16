<?php

declare(strict_types=1);

namespace App\Modules\Finance\Livewire;

use App\Modules\Finance\Actions\SortEntry;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Queries\AccountBoard;
use App\Modules\Finance\Queries\AccountJournal;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Contracts\View\View;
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

    public string $error = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('finance.view'), 403);
    }

    public function pickAccount(string $publicId): void
    {
        $this->account = $publicId;
        $this->reset('sorting', 'sortTarget', 'notice', 'error');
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

    public function render(AccountBoard $board, AccountJournal $journal, BranchContext $context, Branches $branches, Settings $settings): View
    {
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
                $sortChoices = Account::query()->where('unsorted', false)->whereNull('archived_at')
                    ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $sortEntry->branch_id))
                    ->orderBy('id')->get();
            }
        }

        // Chaque ligne s'affiche à l'heure de la salle d'où elle vient.
        $tz = (string) $settings->get('organization.timezone');
        $zones = [];
        foreach (array_keys($branches->names()) as $id) {
            $zones[$id] = $branches->timezone($id) ?? $tz;
        }

        return view('finance::livewire.treasury', [
            'groups' => $groups,
            'current' => $current,
            'journal' => $current !== null ? $journal->of($current['account']) : null,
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
        ])->title(Translate::text('finance::finance.title'));
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
