<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleReceiptPrint;
use Illuminate\Support\Facades\DB;

/**
 * Note une impression du reçu : la première est l'original, chaque suivante un duplicata
 * (« *** DUPLICATA *** » sur le papier), pour qu'un reçu ne serve pas deux fois.
 */
final readonly class RecordReceiptPrint
{
    public function handle(Sale $sale, ?int $by = null): SaleReceiptPrint
    {
        return DB::transaction(function () use ($sale, $by): SaleReceiptPrint {
            Sale::query()->withoutGlobalScope('branch')->whereKey($sale->id)->lockForUpdate()->first();
            $copy = SaleReceiptPrint::query()->where('sale_id', $sale->id)->exists();

            return SaleReceiptPrint::query()->create(['sale_id' => $sale->id, 'duplicate' => $copy, 'printed_by' => $by]);
        });
    }
}
