<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Queries\ClientExport;
use App\Modules\Clients\Queries\ClientListing;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Spreadsheet\SpreadsheetWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Exporte en Excel les clients de la liste telle qu'elle est affichée (filtre, recherche, tri).
 * Réservé à la direction. Envoyé par formulaire : la recherche ne passe pas dans l'adresse.
 */
final class ClientExportController
{
    public function __invoke(Request $request, ClientListing $listing, ClientExport $export, BranchContext $context): BinaryFileResponse
    {
        abort_unless(Gate::allows('clients.export'), 403);
        $filter = (string) $request->string('filtre', ClientListing::ALL);
        abort_if($filter === ClientListing::PRE, 404);
        $search = mb_substr((string) $request->string('q'), 0, 100);
        $sort = $request->string('tri')->toString() === ClientListing::SORT_NAME ? ClientListing::SORT_NAME : ClientListing::SORT_RECENT;
        $branchId = $context->id();
        $segments = $listing->segments($branchId);

        $path = SpreadsheetWriter::xlsx($export->header(), $export->rows($filter, $search, $sort, $segments, $branchId), Translate::text('clients::clients.export.sheet'));
        $name = Translate::text('clients::clients.export.file', ['date' => CarbonImmutable::now()->format('Y-m-d')]).'.xlsx';

        return response()->download($path, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }
}
