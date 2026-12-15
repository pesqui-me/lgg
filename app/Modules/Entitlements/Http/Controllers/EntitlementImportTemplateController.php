<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Http\Controllers;

use App\Modules\Entitlements\Enums\ImportColumn;
use App\Support\I18n\Translate;
use App\Support\Spreadsheet\SpreadsheetWriter;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Modèle Excel à remplir quand l'ancien logiciel n'exporte rien d'utilisable : les en-têtes que la
 * reprise reconnaît, dans la langue de la personne, et deux lignes d'exemple fictives (un
 * abonnement en pause, un carnet).
 */
final class EntitlementImportTemplateController
{
    public function __invoke(): BinaryFileResponse
    {
        abort_unless(Gate::allows('entitlements.import'), 403);

        $columns = ImportColumn::template();
        $header = array_map(fn (ImportColumn $c): string => Translate::text('entitlements::entitlements.import.fields.'.$c->value), $columns);
        $examples = array_map(
            fn (string $which): array => array_map(fn (ImportColumn $c): string => Translate::text('entitlements::entitlements.import.example.'.$which.'.'.$c->value), $columns),
            ['membership', 'pass'],
        );
        $path = SpreadsheetWriter::xlsx($header, $examples, Translate::text('entitlements::entitlements.import.template_sheet'));

        return response()->download($path, Translate::text('entitlements::entitlements.import.template_file').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }
}
