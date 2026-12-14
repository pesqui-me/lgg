<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Enums\DuplicateMode;
use App\Modules\Clients\Enums\ImportField;
use App\Modules\Clients\Enums\ImportOutcome;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientImport;
use App\Modules\Clients\Models\ClientImportRow;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\SpreadsheetUnreadable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lit un fichier de clients (Excel ou CSV), repère la ligne des en-têtes et les colonnes connues,
 * garde les lignes, puis les vérifie. Rien n'est créé ici : on montre d'abord ce qui va se passer.
 * Le fichier n'est pas gardé ; les imports de plus de 30 jours sont effacés au passage.
 */
final readonly class StartClientImport
{
    /** La ligne des en-têtes est cherchée dans les premières lignes (titre, ligne vide au-dessus). */
    private const int HEADER_SEARCH = 10;

    private const int INSERT_CHUNK = 500;

    public function __construct(
        private AnalyzeClientImport $analyze,
        private Branches $branches,
    ) {}

    public function handle(string $path, string $fileName, ?int $branchId, ?int $by = null): ClientImport
    {
        if ($branchId !== null && ! $this->branches->exists($branchId)) {
            throw ClientRefused::because('unknown_branch');
        }

        try {
            $rows = SpreadsheetReader::read($path, pathinfo($fileName, PATHINFO_EXTENSION));
        } catch (SpreadsheetUnreadable $e) {
            throw ClientRefused::because('import_'.$e->reason);
        }

        $headerLine = $this->headerLine($rows);
        $headers = $rows[$headerLine];
        $data = array_filter($rows, fn (int $line): bool => $line > $headerLine, ARRAY_FILTER_USE_KEY);
        if ($data === []) {
            throw ClientRefused::because('import_empty');
        }
        $width = max(count($headers), ...array_map(count(...), $data));
        $headers = array_pad($headers, $width, '');

        // Les imports oubliés (et leurs lignes, qui contiennent des données personnelles) s'effacent.
        ClientImport::query()->where('created_at', '<', CarbonImmutable::now()->subDays(ClientImport::KEEP_DAYS))->delete();

        $import = DB::transaction(function () use ($fileName, $branchId, $by, $headers, $headerLine, $data): ClientImport {
            $import = ClientImport::query()->create([
                'branch_id' => $branchId,
                'file_name' => mb_substr(basename($fileName), 0, 190),
                'headers' => $headers,
                'header_line' => $headerLine,
                'mapping' => self::mapping($headers),
                'duplicates' => DuplicateMode::Skip,
                'created_by' => $by,
            ]);

            foreach (array_chunk($data, self::INSERT_CHUNK, true) as $chunk) {
                $insert = [];
                foreach ($chunk as $line => $cells) {
                    $insert[] = [
                        'import_id' => $import->id,
                        'line' => $line,
                        'cells' => json_encode($cells, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'outcome' => ImportOutcome::Ready->value,
                    ];
                }
                ClientImportRow::query()->insert($insert);
            }

            return $import;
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
            $field = ImportField::fromHeader($header);
            if ($field !== null && ! isset($mapping[$field->value])) {
                $mapping[$field->value] = $column;
            }
        }

        return $mapping;
    }

    /**
     * Première ligne qui ressemble à des en-têtes (au moins deux noms de colonne connus) ;
     * à défaut, la première ligne du fichier.
     *
     * @param  array<int, list<string>>  $rows
     */
    private function headerLine(array $rows): int
    {
        $first = (int) array_key_first($rows);
        foreach (array_slice($rows, 0, self::HEADER_SEARCH, true) as $line => $cells) {
            $known = count(array_filter($cells, fn (string $cell): bool => ImportField::fromHeader($cell) !== null));
            if ($known >= 2) {
                return $line;
            }
        }

        return $first;
    }
}
