<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Models\Sale;
use App\Support\Commands\CommandResult;
use App\Support\Commands\CommandSource;
use Illuminate\Support\Facades\Gate;

/**
 * Les ventes pour la barre de commande, par leur numéro : « CAL-001282 », « CAL 1282 » ou « 1282 »
 * (dans la succursale regardée, ou toutes pour un admin).
 */
final readonly class SaleCommands implements CommandSource
{
    public function __construct(
        private Branches $branches,
        private BranchCodes $codes,
        private Clients $clients,
        private BranchClock $clock,
    ) {}

    public function search(string $term, ?int $branchId, int $limit): array
    {
        if (! Gate::allows('sales.view') || preg_match('/^([a-z]{1,6})?[\s-]?0*(\d{1,9})$/i', trim($term), $m) !== 1) {
            return [];
        }

        $query = Sale::query()->with(['payments', 'refunds'])->where('number', (int) $m[2]);
        if ($m[1] !== '') {
            $branch = $this->branches->findByCode(mb_strtoupper($m[1]));
            if ($branch === null) {
                return [];
            }
            $query->where('branch_id', $branch->id);
        }

        $sales = $query->orderByDesc('created_at')->limit($limit)->get();
        if ($sales->isEmpty()) {
            return [];
        }

        $personIds = [];
        foreach ($sales as $sale) {
            if ($sale->person_id !== null) {
                $personIds[$sale->person_id] = true;
            }
        }
        $cards = $this->clients->findMany(array_keys($personIds));
        $locale = app()->getLocale();

        $results = [];
        foreach ($sales as $sale) {
            $status = $sale->status();
            $day = $sale->created_at->setTimezone($this->clock->timezone($sale->branch_id))->settings(['locale' => $locale])->isoFormat('D MMM');
            $parts = [$sale->total()->format($locale)];
            if ($sale->person_id === null) {
                $parts[] = __('sales::sales.walk_in.name');
            } elseif (isset($cards[$sale->person_id])) {
                $parts[] = $cards[$sale->person_id]->name;
            }
            $parts[] = $day;
            if ($status !== SaleStatus::Paid) {
                $parts[] = $status->label();
            }

            $results[] = new CommandResult(
                'sales::sales.command.group',
                20,
                __('sales::sales.command.sale', ['reference' => $sale->reference($this->codes->code($sale->branch_id))]),
                implode(' · ', $parts),
                route('sales.show', $sale->public_id),
                'receipt',
                match ($status) {
                    SaleStatus::Refunded, SaleStatus::Unpaid => 'danger',
                    SaleStatus::Partial, SaleStatus::PartlyRefunded => 'warning',
                    SaleStatus::Paid, SaleStatus::Cancelled, SaleStatus::WrittenOff => 'neutral',
                },
            );
        }

        return $results;
    }
}
