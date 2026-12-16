<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\ReceiptSheet;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Reçu imprimable d'une vente, au format de la salle (ticket 80 ou 58 mm, ou A4), dans la langue
 * de la personne connectée. `?imprimer=1` lance l'impression dès que le reçu est prêt (caisse).
 */
final readonly class ReceiptController
{
    public function __invoke(Request $request, string $sale, ReceiptSheet $sheet, Branding $branding): View
    {
        abort_unless(Gate::allows('sales.view'), 403);
        $model = Sale::query()->where('public_id', $sale)->firstOrFail();

        return view('sales::receipt', [
            'r' => $sheet->for($model, app()->getLocale()),
            'brand' => $branding->current(),
            'printUrl' => route('sales.receipt.printed', $model->public_id),
            'autoPrint' => $request->boolean('imprimer'),
            'online' => false,
        ]);
    }
}
