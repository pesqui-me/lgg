<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Http\Controllers;

use App\Modules\Entitlements\Actions\RunEntitlementImport;
use App\Modules\Entitlements\Models\EntitlementImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Un paquet de lignes d'une reprise d'abonnements. Le navigateur rappelle cette adresse jusqu'à
 * « finished » : une requête courte à chaque fois, et la barre de progression avance.
 */
final class EntitlementImportStepController
{
    public function __invoke(EntitlementImport $import, RunEntitlementImport $run): JsonResponse
    {
        abort_unless(Gate::allows('entitlements.import'), 403);
        $by = auth()->id();

        return response()->json($run->handle($import, is_int($by) ? $by : null));
    }
}
