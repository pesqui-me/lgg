<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Sales\Models\SaleQuote;
use App\Modules\Sales\Queries\Quotes;
use Illuminate\Contracts\View\View;

/**
 * Le pro-forma en ligne, pour l'entreprise (e-mail, QR code) : le lien est signé, il s'ouvre sans
 * compte, dans la langue du pro-forma.
 */
final readonly class PublicQuoteController
{
    public function __invoke(string $quote, Quotes $quotes, Branding $branding): View
    {
        $model = SaleQuote::query()->withoutGlobalScope('branch')->where('public_id', $quote)->firstOrFail();
        app()->setLocale($model->locale);

        return view('sales::invoice', [
            'p' => $quotes->paper($model),
            'brand' => $branding->current(),
            'autoPrint' => false,
            'online' => true,
        ]);
    }
}
