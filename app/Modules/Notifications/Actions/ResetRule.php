<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Notifications\Models\NotificationRule;

/**
 * Supprime la surcharge : la règle redevient celle du niveau au-dessus.
 */
final readonly class ResetRule
{
    public function handle(string $code, ?int $branchId): void
    {
        NotificationRule::query()->where('code', $code)->where('branch_id', $branchId)->delete();
    }
}
