<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Http\Controllers;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Enums\ImportRowOutcome;
use App\Modules\Entitlements\Models\EntitlementImport;
use App\Modules\Entitlements\Models\EntitlementImportRow;
use App\Modules\Entitlements\Support\ImportReport;
use App\Support\I18n\Translate;
use App\Support\Spreadsheet\SpreadsheetWriter;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Rapport d'une reprise : chaque ligne qui n'est pas devenue un abonnement, ou qui porte un point à
 * vérifier, avec la raison, suivie des colonnes du fichier d'origine. On corrige et on recommence :
 * les lignes déjà reprises seront reconnues et laissées de côté.
 */
final class EntitlementImportReportController
{
    private const int CHUNK = 500;

    public function __invoke(EntitlementImport $import, Clients $clients): BinaryFileResponse
    {
        abort_unless(Gate::allows('entitlements.import'), 403);

        $header = [
            Translate::text('entitlements::entitlements.import.report.line'),
            Translate::text('entitlements::entitlements.import.report.result'),
            Translate::text('entitlements::entitlements.import.report.reason'),
            Translate::text('entitlements::entitlements.import.report.client'),
            ...$import->headers,
        ];
        $rows = function () use ($import, $clients): \Generator {
            $query = EntitlementImportRow::query()->where('import_id', $import->id)
                ->where(fn ($q) => $q->where('outcome', '!=', ImportRowOutcome::Imported->value)->orWhereNotNull('warnings'))
                ->orderBy('id');
            foreach ($query->lazyById(self::CHUNK)->chunk(self::CHUNK) as $chunk) {
                $people = $clients->findMany(array_values(array_unique(array_filter($chunk->pluck('person_id')->all(), is_int(...)))));
                foreach ($chunk as $row) {
                    $person = $row->person_id === null ? null : ($people[$row->person_id] ?? null);
                    yield [
                        (string) $row->line,
                        Translate::text('entitlements::entitlements.import.outcomes.'.$row->outcome->value),
                        ImportReport::reasons($row),
                        $person === null ? '' : trim($person->code.' '.$person->name),
                        ...$row->cells,
                    ];
                }
            }
        };
        $path = SpreadsheetWriter::xlsx($header, $rows(), Translate::text('entitlements::entitlements.import.report.sheet'));
        $name = pathinfo($import->file_name, PATHINFO_FILENAME).' - '.Translate::text('entitlements::entitlements.import.report.file');

        return response()->download($path, $name.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }
}
