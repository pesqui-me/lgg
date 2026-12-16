<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Sales\Models\SaleInvoice;
use App\Modules\Sales\Queries\Invoices;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Une facture ou un avoir en page A4, dans la langue de la facture (pas celle de la personne
 * connectée : c'est la pièce envoyée). `?imprimer=1` lance l'impression dès que la page est prête.
 */
final readonly class InvoiceController
{
    public function __invoke(Request $request, string $invoice, Invoices $invoices, Branding $branding): View
    {
        abort_unless(Gate::allows('sales.view'), 403);
        // Le cloisonnement s'applique : la facture d'une autre succursale n'est pas trouvée.
        $model = SaleInvoice::query()->where('public_id', $invoice)->firstOrFail();

        return view('sales::invoice', [
            'p' => $invoices->paper($model),
            'brand' => $branding->current(),
            'autoPrint' => $request->boolean('imprimer'),
            'online' => false,
        ]);
    }
}
