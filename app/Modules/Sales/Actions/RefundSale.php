<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Events\SaleRefunded;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Queries\BranchCodes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Rembourse une vente en entier : un encaissement négatif est ajouté (rien n'est effacé)
 * et les droits d'accès vendus sont annulés avec le même motif.
 */
final readonly class RefundSale
{
    public function __construct(
        private Entitlements $entitlements,
        private BranchCodes $branches,
        private Offers $offers,
    ) {}

    public function handle(Sale $sale, PaymentMethod $method, string $reason, ?int $by = null): Sale
    {
        $reason = trim($reason);
        if ($sale->refunded_at !== null) {
            throw SaleRefused::because('already_refunded');
        }
        if (mb_strlen($reason) < 5) {
            throw SaleRefused::because('reason_required');
        }
        if ($method === PaymentMethod::Online) {
            throw SaleRefused::because('payment_invalid');
        }
        $sale->load(['payments', 'lines']);
        $paid = $sale->paid();

        DB::transaction(function () use ($sale, $method, $reason, $by, $paid): void {
            if ($paid->isPositive()) {
                SalePayment::query()->create([
                    'sale_id' => $sale->id,
                    'branch_id' => $sale->branch_id,
                    'method' => $method,
                    'amount_minor' => -$paid->amountMinor,
                    'currency' => $sale->currency,
                    'created_by' => $by,
                ]);
            }
            foreach ($sale->lines as $line) {
                if ($line->entitlement_id !== null) {
                    $this->entitlements->cancel($line->entitlement_id, $reason, $by);
                }
            }
            // Les places prises sur une promotion limitée sont rendues.
            $this->offers->releasePromotions($sale->public_id);
            $sale->forceFill(['refunded_at' => CarbonImmutable::now(), 'refund_reason' => $reason, 'refunded_by' => $by])->save();

            SaleRefunded::dispatch(
                $sale->id,
                $sale->branch_id,
                $sale->reference($this->branches->code($sale->branch_id)),
                $paid->format((string) config('app.locale')),
                $paid->amountMinor,
                $reason,
                $by,
            );
        });

        return $sale->load(['payments', 'lines']);
    }
}
