<?php

declare(strict_types=1);

namespace App\Modules\Finance\Livewire;

use App\Modules\Finance\Actions\AnswerApproval;
use App\Modules\Finance\Enums\ApprovalLevel;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Approval;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * « À accorder » : les dépenses qui attendent la réponse de la personne connectée (demandées avant de
 * payer, ou payées et à valider). La direction voit tout ; le gérant, son palier dans sa salle, sauf ce
 * qu'il a lui-même saisi. Rien d'affiché quand il n'y a rien.
 */
final class ApprovalsPanel extends Component
{
    /** L'élément qu'on refuse (on demande pourquoi), « type:id ». */
    public string $refusing = '';

    public string $why = '';

    public string $error = '';

    public string $done = '';

    public function answer(string $subject, string $publicId, bool $yes, AnswerApproval $answer): void
    {
        abort_unless(Gate::any(['finance.approve', 'finance.configure']), 403);
        abort_unless(in_array($subject, [Approval::EXPENSE, Approval::REQUEST], true), 404);
        $me = auth()->id();
        abort_unless(is_int($me), 403);
        try {
            $answer->handle($subject, $publicId, $yes, $me, $yes ? '' : $this->why);
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->reset('refusing', 'why', 'error');
        $this->done = Translate::text('finance::finance.approvals.'.($yes ? 'granted' : 'refused'));
        $this->dispatch('finance-approval-answered');
    }

    public function startRefuse(string $key): void
    {
        $this->refusing = $key;
        $this->reset('why', 'error');
    }

    public function render(BranchContext $context, Branches $branches, StaffDirectory $staff): View
    {
        $direction = Gate::allows('finance.configure');
        $manager = Gate::allows('finance.approve');
        $me = auth()->id();
        /** @var Collection<int, Expense|ExpenseRequest> $items */
        $items = collect();
        if ($direction || $manager) {
            $requests = ExpenseRequest::query()->with(['category.parent', 'account'])->whereDoesntHave('approval')
                ->when(! $direction, fn ($q) => $q->where('level', ApprovalLevel::Manager)->where('created_by', '!=', $me))
                ->orderBy('created_at')->get();
            $paid = Expense::query()->with(['category.parent', 'account'])->whereNotNull('approval_level')
                ->whereDoesntHave('approval')->whereDoesntHave('cancellation')
                ->when(! $direction, fn ($q) => $q->where('approval_level', ApprovalLevel::Manager)->where('created_by', '!=', $me))
                ->orderBy('created_at')->get();
            $items = $requests->toBase()->concat($paid->toBase())->sortBy(fn ($i) => $i->created_at->getTimestamp())->values();
        }

        return view('finance::livewire.approvals', [
            'items' => $items,
            'branches' => $branches->names(),
            'consolidated' => $context->id() === null,
            'people' => $staff->names(array_values(array_unique(array_filter($items->pluck('created_by')->all(), fn ($id): bool => is_int($id))))),
            'locale' => app()->getLocale(),
        ]);
    }
}
