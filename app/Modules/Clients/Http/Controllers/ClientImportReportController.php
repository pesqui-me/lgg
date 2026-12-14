<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Enums\ImportOutcome;
use App\Modules\Clients\Models\ClientImport;
use App\Modules\Clients\Models\ClientImportRow;
use App\Modules\Clients\Support\ImportReport;
use App\Support\I18n\Translate;
use App\Support\Spreadsheet\SpreadsheetWriter;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Rapport d'un import : chaque ligne qui n'est pas devenue une fiche, ou dont une valeur a été
 * écartée, avec la raison, suivie des colonnes du fichier d'origine. On corrige et on réimporte.
 */
final class ClientImportReportController
{
    public function __invoke(ClientImport $import): BinaryFileResponse
    {
        abort_unless(Gate::allows('clients.import'), 403);

        $header = [
            Translate::text('clients::clients.import.report.line'),
            Translate::text('clients::clients.import.report.result'),
            Translate::text('clients::clients.import.report.reason'),
            Translate::text('clients::clients.import.report.client'),
            ...$import->headers,
        ];
        $rows = function () use ($import): \Generator {
            $query = ClientImportRow::query()->with('person')->where('import_id', $import->id)
                ->where(fn ($q) => $q->whereNotIn('outcome', [ImportOutcome::Created->value, ImportOutcome::Completed->value])->orWhereNotNull('warnings'))
                ->orderBy('line');
            foreach ($query->lazyById(500) as $row) {
                yield [
                    (string) $row->line,
                    Translate::text('clients::clients.import.outcomes.'.$row->outcome->value),
                    ImportReport::reasons($row),
                    $row->person === null ? '' : trim($row->person->code.' '.$row->person->fullName()),
                    ...$row->cells,
                ];
            }
        };
        $path = SpreadsheetWriter::xlsx($header, $rows(), Translate::text('clients::clients.import.report.sheet'));
        $name = pathinfo($import->file_name, PATHINFO_FILENAME).' - '.Translate::text('clients::clients.import.report.file');

        return response()->download($path, $name.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }
}
