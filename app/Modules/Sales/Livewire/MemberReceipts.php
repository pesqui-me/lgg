<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\BranchCodes;
use App\Modules\Sales\Queries\ReceiptSheet;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * « Mes reçus », sur le téléphone du client : ses derniers achats, chacun avec son reçu en ligne
 * (à montrer, à imprimer). Rien quand il n'a jamais rien acheté au comptoir.
 */
final class MemberReceipts extends Component
{
    /** Reçus montrés, les plus récents. */
    private const int SHOWN = 8;

    #[Locked]
    public string $token;

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    public function render(Clients $clients, ReceiptSheet $sheet, BranchCodes $codes, BranchClock $clock): View
    {
        $client = $clients->byCardToken($this->token);
        $locale = app()->getLocale();
        $sales = $client === null ? collect() : Sale::query()->withoutGlobalScope('branch')
            ->with(['lines', 'payments', 'refunds'])
            ->where('person_id', $client->id)
            ->latest('created_at')->latest('id')
            ->limit(self::SHOWN)
            ->get();

        return view('sales::livewire.member-receipts', [
            'receipts' => $sales->map(function (Sale $sale) use ($sheet, $codes, $clock, $locale): array {
                $first = $sale->lines->first();
                $more = $sale->lines->count() - 1;
                $status = $sale->status();

                return [
                    'id' => $sale->public_id,
                    'what' => ($first !== null ? ($first->quantity > 1 ? $first->quantity.' × ' : '').$first->label : '').($more > 0 ? ' +'.$more : ''),
                    'when' => $sale->created_at->setTimezone($clock->timezone($sale->branch_id))->settings(['locale' => $locale])->isoFormat('D MMM YYYY'),
                    'reference' => $sale->reference($codes->code($sale->branch_id)),
                    'amount' => $sale->total()->format($locale),
                    'note' => match (true) {
                        $status === SaleStatus::Cancelled, $status === SaleStatus::Refunded, $status === SaleStatus::PartlyRefunded => $status->label(),
                        $sale->tab_id !== null && $sale->balance()->isPositive() => __('sales::sales.tab.member.on_tab'),
                        default => '',
                    },
                    'url' => $sheet->link($sale),
                ];
            })->all(),
        ]);
    }
}
