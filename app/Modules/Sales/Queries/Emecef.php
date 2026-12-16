<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Sales\Enums\NormalizationStatus;
use App\Modules\Sales\Models\EmecefAccount;
use App\Modules\Sales\Models\InvoiceNormalization;
use App\Modules\Sales\Models\SaleInvoice;

/** Les factures normalisées : le compte e-MECeF d'une salle et où en est chaque facture. */
final readonly class Emecef
{
    public function account(int $branchId): ?EmecefAccount
    {
        return EmecefAccount::query()->withoutGlobalScope('branch')->where('branch_id', $branchId)->first();
    }

    /** L'e-MECeF est allumé dans cette salle : ses factures passent par la DGI. */
    public function enabled(int $branchId): bool
    {
        return $this->account($branchId)?->enabled === true;
    }

    /** Le dernier passage de la facture par l'e-MECeF, s'il y en a un. */
    public function latest(SaleInvoice $invoice): ?InvoiceNormalization
    {
        return InvoiceNormalization::query()->withoutGlobalScope('branch')
            ->where('invoice_id', $invoice->id)->orderByDesc('id')->first();
    }

    /** Le passage réussi de la facture : son code MECeF/DGI et son QR code. */
    public function confirmed(SaleInvoice $invoice): ?InvoiceNormalization
    {
        return InvoiceNormalization::query()->withoutGlobalScope('branch')
            ->where('invoice_id', $invoice->id)->where('status', NormalizationStatus::Confirmed)->orderByDesc('id')->first();
    }
}
