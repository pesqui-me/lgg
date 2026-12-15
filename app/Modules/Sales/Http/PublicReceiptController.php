<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\ReceiptSheet;
use Illuminate\Contracts\View\View;

/**
 * Le reçu en ligne, pour le client (QR code du ticket, WhatsApp, e-mail) : le lien est signé, il
 * s'ouvre sans compte, dans la langue de la salle.
 */
final readonly class PublicReceiptController
{
    public function __invoke(string $sale, ReceiptSheet $sheet, Branding $branding): View
    {
        $model = Sale::query()->withoutGlobalScope('branch')->where('public_id', $sale)->firstOrFail();
        $locale = $sheet->clientLocale($model);
        app()->setLocale($locale);

        return view('sales::receipt', [
            'r' => $sheet->for($model, $locale),
            'brand' => $branding->current(),
            'printUrl' => null,
            'autoPrint' => false,
            'online' => true,
        ]);
    }
}
