<?php

declare(strict_types=1);

namespace App\Modules\Finance\Data;

use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Finance\Models\Recurring;
use App\Modules\Finance\Models\RecurringSkip;
use Carbon\CarbonImmutable;

/** Une échéance d'une dépense qui revient, et ce qu'on en a fait (calculé, jamais stocké). */
final readonly class Bill
{
    public const string PAID = 'paid';

    public const string ASKED = 'asked';

    public const string SKIPPED = 'skipped';

    public const string LATE = 'late';

    public const string SOON = 'soon';

    public const string LATER = 'later';

    public function __construct(
        public Recurring $recurring,
        /** Le 1er du mois de l'échéance. */
        public CarbonImmutable $month,
        public CarbonImmutable $due,
        public string $state,
        public ?Expense $expense = null,
        public ?ExpenseRequest $request = null,
        public ?RecurringSkip $skip = null,
    ) {}

    public function open(): bool
    {
        return in_array($this->state, [self::LATE, self::SOON, self::LATER], true);
    }

    public function key(): string
    {
        return $this->recurring->public_id.'@'.$this->month->format('Y-m');
    }
}
