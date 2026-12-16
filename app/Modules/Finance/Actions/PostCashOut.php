<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseShare;
use App\Modules\Finance\Support\BudgetWatch;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Sales\Events\CashOutRecorded;
use Illuminate\Support\Facades\DB;

/**
 * Reprend une sortie de caisse dans les dépenses de la salle : même catégorie (celles de la caisse
 * ont la leur ici ; une catégorie ajoutée par la direction va dans « Imprévus et autres », son nom en
 * note), payée avec le tiroir. Aucune écriture sur un compte : l'argent n'avait pas quitté la caisse.
 */
final readonly class PostCashOut
{
    public const string SOURCE = 'cash_out';

    public function __construct(private Branches $branches, private BudgetWatch $budgets) {}

    public function handle(CashOutRecorded $out): ?Expense
    {
        $expense = DB::transaction(function () use ($out): ?Expense {
            $exists = Expense::query()->withoutGlobalScope('branch')
                ->where('source_type', self::SOURCE)->where('source_ref', $out->publicId)->exists();
            if ($exists) {
                return null;
            }
            $category = Category::query()->where('key', $out->category)->whereNotNull('parent_id')->first()
                ?? Category::query()->where('key', 'other')->first();
            $tz = $this->branches->timezone($out->branchId) ?? (string) config('app.timezone');
            $expense = Expense::query()->withoutGlobalScope('branch')->create([
                'branch_id' => $out->branchId,
                'kind' => ExpenseKind::Expense,
                'account_id' => null,
                'category_id' => $category?->id,
                'amount_minor' => $out->amountMinor,
                'currency' => $out->currency,
                'occurred_on' => $out->at->setTimezone($tz)->toDateString(),
                'label' => mb_substr($out->reason, 0, 200),
                'note' => $out->categoryLabel !== '' ? mb_substr($out->categoryLabel, 0, 255) : null,
                'source_type' => self::SOURCE,
                'source_ref' => $out->publicId,
                'created_by' => $out->by,
                // Le justificatif est resté avec la sortie de caisse : on note seulement qu'il existe.
                'photo_added_at' => $out->hasPhoto ? $out->at : null,
            ]);
            ExpenseShare::query()->create(['expense_id' => $expense->id, 'branch_id' => $out->branchId, 'percent' => 100, 'amount_minor' => $out->amountMinor]);

            return $expense;
        });
        if ($expense !== null) {
            $this->budgets->after($expense);
        }

        return $expense;
    }
}
