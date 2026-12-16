<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\CategoryFlow;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Budget;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Support\Amounts;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Pose, change ou retire (montant vide) le budget d'une catégorie de dépense pour une salle et un mois.
 * Un budget à 0 est permis : « rien de prévu », la première dépense prévient.
 */
final readonly class SetBudget
{
    public function __construct(private Branches $branches, private Settings $settings) {}

    public function handle(int $branchId, string $categoryId, string $month, string $amount, ?int $by = null): ?Budget
    {
        if (! $this->branches->exists($branchId)) {
            throw FinanceRefused::because('branch', 'branch');
        }
        $category = Category::query()->where('public_id', $categoryId)->first();
        if ($category === null || $category->flow !== CategoryFlow::Out || $category->isArchived()) {
            throw FinanceRefused::because('category', 'category');
        }
        $first = self::month($month);
        $existing = Budget::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)->where('category_id', $category->id)->whereDate('month', $first->toDateString())->first();
        if (trim($amount) === '') {
            $existing?->delete();

            return null;
        }
        $money = Amounts::parse($amount, $existing->currency ?? (string) $this->settings->get('organization.currency'), 'amount');
        if ($existing !== null) {
            $existing->update(['amount_minor' => $money->amountMinor]);

            return $existing;
        }

        return Budget::query()->create([
            'branch_id' => $branchId,
            'category_id' => $category->id,
            'month' => $first->toDateString(),
            'amount_minor' => $money->amountMinor,
            'currency' => $money->currency->code,
            'created_by' => $by,
        ]);
    }

    /** Le 1er du mois écrit AAAA-MM. */
    public static function month(string $month): CarbonImmutable
    {
        try {
            $first = CarbonImmutable::createFromFormat('!Y-m', $month, 'UTC');
        } catch (Throwable) {
            $first = null;
        }
        if (! $first instanceof CarbonImmutable || $first->format('Y-m') !== $month) {
            throw FinanceRefused::because('budget_month', 'month');
        }

        return $first;
    }
}
