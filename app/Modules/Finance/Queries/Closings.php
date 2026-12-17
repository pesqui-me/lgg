<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Les mois clôturés par la direction (facultatif) : plus rien ne s'y date, ni dépense ni correction,
 * tant qu'ils ne sont pas rouverts. Une clôture vaut pour toutes les salles.
 */
final readonly class Closings
{
    public function isClosed(CarbonImmutable $day): bool
    {
        return DB::table('finance_closings')->whereNull('reopened_at')
            ->whereDate('month', CarbonImmutable::create($day->year, $day->month, 1)?->toDateString() ?? '')->exists();
    }

    /**
     * Les mois clôturés, du plus récent au plus ancien (le 1er du mois, AAAA-MM-JJ).
     *
     * @return list<array{month: string, closed_by: int|null, closed_at: string}>
     */
    public function closed(): array
    {
        $out = [];
        foreach (DB::table('finance_closings')->whereNull('reopened_at')->orderByDesc('month')->get(['month', 'closed_by', 'created_at']) as $r) {
            $out[] = ['month' => substr((string) $r->month, 0, 10), 'closed_by' => $r->closed_by !== null ? (int) $r->closed_by : null, 'closed_at' => (string) $r->created_at];
        }

        return $out;
    }
}
