<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Enums\ImportField;
use App\Support\I18n\Translate;
use App\Support\Spreadsheet\SpreadsheetWriter;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Modèle Excel à remplir : les en-têtes que l'import reconnaît, dans la langue de la personne,
 * et une ligne d'exemple fictive. Toutes les colonnes sont au format texte (zéros de tête gardés).
 */
final class ClientImportTemplateController
{
    public function __invoke(): BinaryFileResponse
    {
        abort_unless(Gate::allows('clients.import'), 403);

        $fields = ImportField::template();
        $header = array_map(fn (ImportField $f): string => Translate::text('clients::clients.import.fields.'.$f->value), $fields);
        $example = array_map(fn (ImportField $f): string => Translate::text('clients::clients.import.example.'.$f->value), $fields);
        $path = SpreadsheetWriter::xlsx($header, [$example], Translate::text('clients::clients.import.template_sheet'));

        return response()->download($path, Translate::text('clients::clients.import.template_file').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }
}
