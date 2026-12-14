<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Actions\RunClientImport;
use App\Modules\Clients\Models\ClientImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Un paquet de lignes d'un import. Le navigateur rappelle cette adresse jusqu'à « finished » :
 * une requête courte à chaque fois (pas de délai dépassé), et la barre de progression avance.
 */
final class ClientImportStepController
{
    public function __invoke(ClientImport $import, RunClientImport $run): JsonResponse
    {
        abort_unless(Gate::allows('clients.import'), 403);
        $by = auth()->id();

        return response()->json($run->handle($import, is_int($by) ? $by : null));
    }
}
