<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Sales\Queries\Tabs;
use App\Modules\Sales\Queries\TabStatement;
use Illuminate\Contracts\View\View;

/**
 * L'ardoise en ligne, pour le client (e-mail, WhatsApp) : le lien est signé, il s'ouvre sans
 * compte, dans la langue de la salle, et montre l'ardoise à jour.
 */
final readonly class PublicTabController
{
    public function __invoke(string $tab, Tabs $tabs, TabStatement $statement, Branding $branding): View
    {
        $model = $tabs->find($tab, null);
        abort_if($model === null, 404);
        $locale = $statement->clientLocale($model);
        app()->setLocale($locale);

        return view('sales::receipt', [
            'r' => $statement->receipt($model, $locale),
            'brand' => $branding->current(),
            'printUrl' => null,
            'autoPrint' => false,
            'online' => true,
        ]);
    }
}
