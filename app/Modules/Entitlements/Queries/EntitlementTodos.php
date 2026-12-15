<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Entitlements\Data\FollowUp;
use App\Support\Home\Todo;
use App\Support\Home\TodoSource;

/**
 * À faire à l'accueil : les abonnements dont c'est le dernier jour, et les clients à rappeler
 * aujourd'hui, sans ceux qui ont déjà répondu (comme sur Relances).
 */
final readonly class EntitlementTodos implements TodoSource
{
    public function __construct(private FollowUps $followUps) {}

    public function todos(int $branchId): array
    {
        $count = count(array_filter($this->followUps->ending($branchId), fn (FollowUp $f): bool => $f->daysLeft === 0 || $f->due !== null));

        return $count === 0 ? [] : [new Todo(
            'entitlements.ending_today',
            'entitlements::entitlements.home.todo_ending_today',
            $count,
            'entitlements.renewals',
            [],
            'calendar-clock',
            10,
            ['entitlements.view'],
        )];
    }
}
