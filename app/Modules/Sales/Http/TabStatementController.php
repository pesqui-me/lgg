<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Sales\Queries\Tabs;
use App\Modules\Sales\Queries\TabStatement;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Le relevé imprimable d'une ardoise, au format du reçu de la salle, dans la langue de la personne
 * connectée. `?imprimer=1` lance l'impression dès que le relevé est prêt.
 */
final readonly class TabStatementController
{
    public function __invoke(Request $request, string $tab, Tabs $tabs, TabStatement $statement, Branding $branding, BranchContext $context): View
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        // Seulement une ardoise de la salle choisie dans l'en-tête.
        $model = $tabs->find($tab, $context->id());
        abort_if($model === null, 404);

        return view('sales::receipt', [
            'r' => $statement->receipt($model, app()->getLocale()),
            'brand' => $branding->current(),
            'printUrl' => null,
            'autoPrint' => $request->boolean('imprimer'),
            'online' => false,
        ]);
    }
}
