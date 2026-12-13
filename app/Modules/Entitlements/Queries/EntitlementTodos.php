<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Support\Home\Todo;
use App\Support\Home\TodoSource;

/**
 * À faire à l'accueil : les abonnements dont c'est le dernier jour, à proposer de renouveler.
 */
final readonly class EntitlementTodos implements TodoSource
{
    public function __construct(private EndingRights $ending) {}

    public function todos(int $branchId): array
    {
        $today = $this->ending->today($branchId);
        $count = count($this->ending->between($branchId, $today, $today));

        return $count === 0 ? [] : [new Todo(
            'entitlements.ending_today',
            'entitlements::entitlements.home.todo_ending_today',
            $count,
            'entitlements.renewals',
            ['periode' => 'aujourdhui'],
            'calendar-clock',
            10,
            ['entitlements.view'],
        )];
    }
}
