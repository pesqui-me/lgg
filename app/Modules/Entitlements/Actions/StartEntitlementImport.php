<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Enums\ImportColumn;
use App\Modules\Entitlements\Enums\ImportRowOutcome;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\EntitlementImport;
use App\Modules\Entitlements\Models\EntitlementImportRow;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\SpreadsheetUnreadable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lit un fichier d'abonnements (Excel ou CSV, export de nogymv2 ou modèle NOGYM) pour une salle,
 * repère la ligne des en-têtes et les colonnes connues, garde les lignes, puis les vérifie. Rien
 * n'est créé ici. Le fichier n'est pas gardé ; les imports de plus de 30 jours sont effacés.
 */
final readonly class StartEntitlementImport
{
    private const int HEADER_SEARCH = 10;

    private const int INSERT_CHUNK = 500;

    public function __construct(
        private AnalyzeEntitlementImport $analyze,
        private Branches $branches,
        private BranchContext $context,
    ) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(string $path, string $fileName, int $branchId, ?int $by = null): EntitlementImport
    {
        if (! $this->branches->exists($branchId)) {
            throw EntitlementRefused::because('transfer_branch');
        }

        try {
            $rows = SpreadsheetReader::read($path, pathinfo($fileName, PATHINFO_EXTENSION));
        } catch (SpreadsheetUnreadable $e) {
            throw EntitlementRefused::because('import_'.$e->reason);
        }

        $headerLine = $this->headerLine($rows);
        $headers = $rows[$headerLine] ?? [];
        $data = array_filter($rows, fn (int $line): bool => $line > $headerLine, ARRAY_FILTER_USE_KEY);
        if ($data === []) {
            throw EntitlementRefused::because('import_empty');
        }
        $width = max(count($headers), ...array_map(count(...), $data));
        $headers = array_pad($headers, $width, '');

        $import = $this->context->consolidated(function () use ($fileName, $branchId, $by, $headers, $headerLine, $data): EntitlementImport {
            // Les imports oubliés (et leurs lignes, qui contiennent des noms) s'effacent.
            EntitlementImport::query()->where('created_at', '<', CarbonImmutable::now()->subDays(EntitlementImport::KEEP_DAYS))->delete();

            return DB::transaction(function () use ($fileName, $branchId, $by, $headers, $headerLine, $data): EntitlementImport {
                $import = EntitlementImport::query()->create([
                    'branch_id' => $branchId,
                    'file_name' => mb_substr(basename($fileName), 0, 190),
                    'headers' => $headers,
                    'header_line' => $headerLine,
                    'mapping' => self::mapping($headers),
                    'offers' => self::previousChoices($branchId),
                    'created_by' => $by,
                ]);
                foreach (array_chunk($data, self::INSERT_CHUNK, true) as $chunk) {
                    $insert = [];
                    foreach ($chunk as $line => $cells) {
                        $insert[] = [
                            'import_id' => $import->id,
                            'line' => $line,
                            'cells' => json_encode($cells, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'outcome' => ImportRowOutcome::Ready->value,
                            'chosen' => false,
                        ];
                    }
                    EntitlementImportRow::query()->insert($insert);
                }

                return $import;
            });
        });

        $this->analyze->handle($import);

        return $import;
    }

    /**
     * Colonne de chaque champ reconnu (la première, si deux colonnes disent la même chose).
     *
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    public static function mapping(array $headers): array
    {
        $mapping = [];
        foreach ($headers as $column => $header) {
            $field = ImportColumn::fromHeader($header);
            if ($field !== null && ! isset($mapping[$field->value])) {
                $mapping[$field->value] = $column;
            }
        }

        return $mapping;
    }

    /**
     * Les formules déjà choisies pour les fichiers précédents de la même salle (l'export des
     * abonnements en pause après celui des actifs) : la plus récente l'emporte.
     *
     * @return array<string, string>
     */
    private static function previousChoices(int $branchId): array
    {
        $choices = [];
        foreach (EntitlementImport::query()->where('branch_id', $branchId)->orderBy('id')->get(['offers']) as $past) {
            $choices = $past->offers + $choices;
        }

        return $choices;
    }

    /**
     * @param  array<int, list<string>>  $rows
     */
    private function headerLine(array $rows): int
    {
        $first = (int) array_key_first($rows);
        foreach (array_slice($rows, 0, self::HEADER_SEARCH, true) as $line => $cells) {
            $known = count(array_filter($cells, fn (string $cell): bool => ImportColumn::fromHeader($cell) !== null));
            if ($known >= 2) {
                return $line;
            }
        }

        return $first;
    }
}
