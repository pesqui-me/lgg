<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Sales\Actions\EmailInvoice;
use App\Modules\Sales\Actions\NormalizeInvoice;
use App\Modules\Sales\Enums\NormalizationStatus;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\SaleInvoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** « Réessayer » sur une facture que l'e-MECeF n'a pas normalisée : nouvel essai, puis l'e-mail. */
final readonly class InvoiceNormalizeController
{
    public function __invoke(string $invoice, NormalizeInvoice $normalize, EmailInvoice $email): RedirectResponse
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $model = SaleInvoice::query()->where('public_id', $invoice)->firstOrFail();
        try {
            if ($normalize->handle($model)->status === NormalizationStatus::Confirmed) {
                $email->handle($model);
            }
        } catch (SaleRefused) {
            // L'e-MECeF a été coupé : rien à faire, la page le dit.
        }

        return redirect()->route('sales.invoice', $model->public_id);
    }
}
