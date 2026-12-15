<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Entitlements\Enums\ImportRowOutcome;
use App\Modules\Entitlements\Models\EntitlementImport;
use App\Modules\Entitlements\Models\EntitlementImportRow;
use App\Modules\Entitlements\Support\ImportLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Ce que l'écran de reprise des abonnements montre : le décompte par résultat, les lignes d'un
 * résultat, les formules du fichier, les imports récents.
 */
final class EntitlementImports
{
    public const int PAGE = 100;

    /**
     * @return array<string, int> résultat → nombre de lignes (tous les résultats présents)
     */
    public static function counts(EntitlementImport $import): array
    {
        $counts = array_fill_keys(array_map(fn (ImportRowOutcome $o): string => $o->value, ImportRowOutcome::cases()), 0);
        $rows = EntitlementImportRow::query()->where('import_id', $import->id)
            ->selectRaw('outcome, COUNT(*) AS n')->groupBy('outcome')->toBase()->get();
        foreach ($rows as $row) {
            $counts[(string) $row->outcome] = (int) $row->n;
        }

        return $counts;
    }

    /** Lignes prêtes qui portent un point à vérifier (chevauchement, pause sans dates). */
    public static function warned(EntitlementImport $import): int
    {
        return EntitlementImportRow::query()->where('import_id', $import->id)->whereNotNull('warnings')
            ->whereIn('outcome', [ImportRowOutcome::Ready->value, ImportRowOutcome::Imported->value])->count();
    }

    /**
     * @param  list<ImportRowOutcome>  $outcomes
     * @return Collection<int, EntitlementImportRow>
     */
    public static function rows(EntitlementImport $import, array $outcomes, bool $warnedOnly = false, int $limit = self::PAGE): Collection
    {
        return EntitlementImportRow::query()->with('entitlement')
            ->where('import_id', $import->id)
            ->whereIn('outcome', array_map(fn (ImportRowOutcome $o): string => $o->value, $outcomes))
            ->when($warnedOnly, fn ($q) => $q->whereNotNull('warnings'))
            ->orderBy('line')->limit($limit)->get();
    }

    /**
     * Les formules du fichier, dans l'ordre où elles apparaissent : libellé tel qu'écrit, nombre
     * de lignes, et la formule NOGYM choisie (public_id, « skip » ou null).
     *
     * @return list<array{key: string, label: string, rows: int, choice: string|null}>
     */
    public static function labels(EntitlementImport $import): array
    {
        $column = $import->mapping['offer'] ?? null;
        if (! is_int($column)) {
            return [];
        }
        $labels = [];
        foreach (EntitlementImportRow::query()->where('import_id', $import->id)->orderBy('id')->lazyById(500, 'id') as $row) {
            $label = trim((string) ($row->cells[$column] ?? ''));
            $key = ImportLine::offerKey($label);
            if ($key === '') {
                continue;
            }
            $labels[$key] ??= ['key' => $key, 'label' => $label, 'rows' => 0, 'choice' => $import->offers[$key] ?? null];
            $labels[$key]['rows']++;
        }

        return array_values($labels);
    }

    /**
     * Jusqu'à trois valeurs non vides par colonne, pour reconnaître une colonne d'un coup d'œil.
     *
     * @return array<int, list<string>>
     */
    public static function samples(EntitlementImport $import, int $per = 3): array
    {
        $samples = array_fill(0, count($import->headers), []);
        foreach (EntitlementImportRow::query()->where('import_id', $import->id)->orderBy('id')->limit(200)->get(['cells']) as $row) {
            foreach ($row->cells as $column => $value) {
                if (! isset($samples[$column]) || $value === '' || count($samples[$column]) >= $per || in_array($value, $samples[$column], true)) {
                    continue;
                }
                $samples[$column][] = mb_strimwidth($value, 0, 40, '…');
            }
        }

        return $samples;
    }

    /**
     * Imports encore consultables (30 jours), les plus récents d'abord.
     *
     * @return Collection<int, EntitlementImport>
     */
    public static function recent(int $limit = 6): Collection
    {
        return EntitlementImport::query()
            ->where('created_at', '>=', CarbonImmutable::now()->subDays(EntitlementImport::KEEP_DAYS))
            ->orderByDesc('id')->limit($limit)->get();
    }

    /** L'import en cours (vérifié mais pas terminé), s'il y en a un. */
    public static function open(): ?EntitlementImport
    {
        return EntitlementImport::query()->whereNull('finished_at')
            ->where('created_at', '>=', CarbonImmutable::now()->subDays(EntitlementImport::KEEP_DAYS))
            ->orderByDesc('id')->first();
    }
}
