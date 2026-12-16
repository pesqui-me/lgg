<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Sales\Models\SaleInvoice;
use App\Modules\Sales\Queries\Invoices;
use Illuminate\Contracts\View\View;

/**
 * La facture en ligne, pour la comptabilité de l'entreprise (e-mail, QR code) : le lien est signé,
 * il s'ouvre sans compte, dans la langue de la facture.
 */
final readonly class PublicInvoiceController
{
    public function __invoke(string $invoice, Invoices $invoices, Branding $branding): View
    {
        $model = SaleInvoice::query()->withoutGlobalScope('branch')->where('public_id', $invoice)->firstOrFail();
        app()->setLocale($model->locale);

        return view('sales::invoice', [
            'p' => $invoices->paper($model),
            'brand' => $branding->current(),
            'autoPrint' => false,
            'online' => true,
        ]);
    }
}
