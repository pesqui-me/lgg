<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Recurring;
use Carbon\CarbonImmutable;

/** Arrête (ou reprend) une dépense qui revient : les échéances payées restent, les suivantes disparaissent. */
final readonly class ArchiveRecurring
{
    public function handle(string $publicId, bool $archive = true): Recurring
    {
        $recurring = Recurring::query()->where('public_id', $publicId)->first();
        if ($recurring === null) {
            throw FinanceRefused::because('bill_missing');
        }
        $recurring->update(['archived_at' => $archive ? CarbonImmutable::now() : null]);

        return $recurring;
    }
}
