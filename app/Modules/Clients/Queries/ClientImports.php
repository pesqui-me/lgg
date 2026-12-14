<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Enums\ImportOutcome;
use App\Modules\Clients\Models\ClientImport;
use App\Modules\Clients\Models\ClientImportRow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Ce que l'écran d'import montre : décompte par résultat, lignes d'un résultat, exemples de
 * valeurs par colonne, imports récents.
 */
final class ClientImports
{
    public const int PAGE = 100;

    /**
     * @return array<string, int> résultat → nombre de lignes (tous les résultats présents)
     */
    public static function counts(ClientImport $import): array
    {
        $counts = array_fill_keys(array_map(fn (ImportOutcome $o): string => $o->value, ImportOutcome::cases()), 0);
        $rows = ClientImportRow::query()->where('import_id', $import->id)
            ->selectRaw('outcome, COUNT(*) AS n')->groupBy('outcome')->toBase()->get();
        foreach ($rows as $row) {
            $counts[(string) $row->outcome] = (int) $row->n;
        }

        return $counts;
    }

    /** Lignes qui portent au moins un avertissement (valeur écartée). */
    public static function warned(ClientImport $import): int
    {
        return ClientImportRow::query()->where('import_id', $import->id)->whereNotNull('warnings')->count();
    }

    /**
     * @param  list<ImportOutcome>  $outcomes
     * @return Collection<int, ClientImportRow>
     */
    public static function rows(ClientImport $import, array $outcomes, bool $warnedOnly = false, int $limit = self::PAGE): Collection
    {
        return ClientImportRow::query()->with('person')
            ->where('import_id', $import->id)
            ->whereIn('outcome', array_map(fn (ImportOutcome $o): string => $o->value, $outcomes))
            ->when($warnedOnly, fn ($q) => $q->whereNotNull('warnings'))
            ->orderBy('line')->limit($limit)->get();
    }

    /**
     * Jusqu'à trois valeurs non vides par colonne, pour reconnaître une colonne d'un coup d'œil.
     *
     * @return array<int, list<string>>
     */
    public static function samples(ClientImport $import, int $per = 3): array
    {
        $samples = array_fill(0, count($import->headers), []);
        $missing = count($import->headers);
        foreach (ClientImportRow::query()->where('import_id', $import->id)->orderBy('id')->limit(200)->get(['cells']) as $row) {
            foreach ($row->cells as $column => $value) {
                if (! isset($samples[$column]) || $value === '' || count($samples[$column]) >= $per || in_array($value, $samples[$column], true)) {
                    continue;
                }
                $samples[$column][] = mb_strimwidth($value, 0, 40, '…');
                if (count($samples[$column]) === $per) {
                    $missing--;
                }
            }
            if ($missing <= 0) {
                break;
            }
        }

        return $samples;
    }

    /**
     * Imports encore consultables (30 jours), les plus récents d'abord.
     *
     * @return Collection<int, ClientImport>
     */
    public static function recent(int $limit = 6): Collection
    {
        return ClientImport::query()
            ->where('created_at', '>=', CarbonImmutable::now()->subDays(ClientImport::KEEP_DAYS))
            ->orderByDesc('id')->limit($limit)->get();
    }

    /** L'import en cours (vérifié mais pas terminé), s'il y en a un. */
    public static function open(): ?ClientImport
    {
        return ClientImport::query()->whereNull('finished_at')
            ->where('created_at', '>=', CarbonImmutable::now()->subDays(ClientImport::KEEP_DAYS))
            ->orderByDesc('id')->first();
    }
}
