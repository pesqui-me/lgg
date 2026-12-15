<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\BranchCodes;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Accueil et caisse : les dernières ventes du jour dans la succursale, pour retrouver un reçu
 * ou vérifier un encaissement d'un geste.
 */
final class HomeRecent extends Component
{
    private const int SHOWN = 6;

    public function render(BranchContext $context, BranchClock $clock, BranchCodes $codes, Clients $clients): View
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return view('sales::livewire.home-recent', ['rows' => [], 'more' => 0]);
        }

        [$from, $to] = $clock->dayRange($clock->today($branchId), $branchId);
        $query = Sale::query()->with(['payments', 'refunds'])->where('created_at', '>=', $from)->where('created_at', '<', $to);
        $total = (clone $query)->count();
        $sales = $query->orderByDesc('created_at')->limit(self::SHOWN)->get();

        $personIds = [];
        foreach ($sales as $sale) {
            if ($sale->person_id !== null) {
                $personIds[$sale->person_id] = true;
            }
        }
        $cards = $clients->findMany(array_keys($personIds));
        $timezone = $clock->timezone($branchId);
        $locale = app()->getLocale();

        $rows = [];
        foreach ($sales as $sale) {
            $status = $sale->status();
            $rows[] = [
                'id' => $sale->public_id,
                'reference' => $sale->reference($codes->code($sale->branch_id)),
                'time' => $sale->created_at->setTimezone($timezone)->format('H:i'),
                'client' => match (true) {
                    $sale->person_id === null => __('sales::sales.walk_in.name'),
                    isset($cards[$sale->person_id]) => $cards[$sale->person_id]->name,
                    default => '',
                },
                'total' => $sale->total()->format($locale),
                'status' => $status,
            ];
        }

        return view('sales::livewire.home-recent', ['rows' => $rows, 'more' => max(0, $total - count($rows))]);
    }
}
