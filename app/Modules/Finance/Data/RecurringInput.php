<?php

declare(strict_types=1);

namespace App\Modules\Finance\Data;

/** Ce qu'on saisit pour une dépense qui revient (Trésorerie › À payer). */
final readonly class RecurringInput
{
    /**
     * @param  array<int, int>  $shares
     */
    public function __construct(
        public int $branchId,
        public string $categoryId,
        public string $label,
        public string $amount,
        public int $day,
        public int $everyMonths = 1,
        /** Premier mois dû (AAAA-MM) ; vide : ce mois-ci. */
        public string $startsOn = '',
        /** Dernier mois dû (AAAA-MM) ; vide : sans fin. */
        public string $endsOn = '',
        public string $accountId = '',
        public string $payee = '',
        public bool $variable = false,
        public array $shares = [],
        public ?int $by = null,
    ) {}
}
