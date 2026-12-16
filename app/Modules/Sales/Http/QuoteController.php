<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Sales\Models\SaleQuote;
use App\Modules\Sales\Queries\Quotes;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Un pro-forma en page A4, dans sa langue. Pour l'équipe : « Transformer en vente » tant qu'il
 * n'est pas vendu, et « Envoyer par e-mail ». `?imprimer=1` lance l'impression dès que la page est prête.
 */
final readonly class QuoteController
{
    public function __invoke(Request $request, string $quote, Quotes $quotes, Branding $branding): View
    {
        abort_unless(Gate::allows('sales.view'), 403);
        // Le cloisonnement s'applique : le pro-forma d'une autre succursale n'est pas trouvé.
        $model = SaleQuote::query()->where('public_id', $quote)->firstOrFail();
        $sale = $quotes->sale($model);

        return view('sales::invoice', [
            'p' => $quotes->paper($model),
            'brand' => $branding->current(),
            'autoPrint' => $request->boolean('imprimer'),
            'online' => false,
            'quote' => [
                'convertUrl' => $sale === null && Gate::allows('sales.sell') ? route('sales.create', ['proforma' => $model->public_id]) : null,
                'saleUrl' => $sale !== null ? route('sales.show', $sale->public_id) : null,
                'emailUrl' => $model->customer_email !== null && Gate::allows('sales.sell') ? route('sales.quote.email', $model->public_id) : null,
                'sentTo' => (string) $request->session()->get('quote_sent', ''),
                'listUrl' => route('sales.quotes'),
            ],
        ]);
    }
}
