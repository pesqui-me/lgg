<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Queries\Closings;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Clôture un mois passé (facultatif, direction) : plus rien ne s'y date tant qu'il n'est pas rouvert.
 * Rouvrir garde la trace de la clôture (qui, quand) et de la réouverture.
 */
final readonly class CloseMonth
{
    public function __construct(private Closings $closings, private Settings $settings) {}

    public function handle(string $month, ?int $by = null, bool $close = true): void
    {
        $first = SetBudget::month($month);
        $today = CarbonImmutable::now((string) $this->settings->get('organization.timezone'));
        if ($close) {
            if ($first->format('Y-m') >= $today->format('Y-m')) {
                throw FinanceRefused::because('close_current');
            }
            if ($this->closings->isClosed($first)) {
                throw FinanceRefused::because('close_done');
            }
            DB::table('finance_closings')->insert(['month' => $first->toDateString(), 'closed_by' => $by, 'created_at' => now()]);

            return;
        }
        $open = DB::table('finance_closings')->whereNull('reopened_at')->whereDate('month', $first->toDateString())
            ->update(['reopened_at' => now(), 'reopened_by' => $by]);
        if ($open === 0) {
            throw FinanceRefused::because('close_not_closed');
        }
    }
}
