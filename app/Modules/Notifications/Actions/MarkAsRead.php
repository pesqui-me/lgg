<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Notifications\Models\StaffNotification;
use Carbon\CarbonImmutable;

final readonly class MarkAsRead
{
    /**
     * Marque comme lues les notifications données (ou toutes) de ce membre du personnel.
     *
     * @param  list<string>|null  $publicIds
     */
    public function handle(int $staffId, ?array $publicIds = null): int
    {
        return StaffNotification::query()
            ->where('staff_id', $staffId)
            ->whereNull('read_at')
            ->when($publicIds !== null, fn ($q) => $q->whereIn('public_id', $publicIds))
            ->update(['read_at' => CarbonImmutable::now()]);
    }
}
