<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Support;

use App\Modules\Entitlements\Enums\ImportRowOutcome;
use App\Modules\Entitlements\Models\EntitlementImportRow;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;

/** Texte lisible de ce qui est arrivé à une ligne de la reprise : la raison, puis les points à vérifier. */
final class ImportReport
{
    public static function reasons(EntitlementImportRow $row): string
    {
        $parts = [];
        if ($row->outcome === ImportRowOutcome::Choose) {
            $parts[] = Translate::text('entitlements::entitlements.import.problems.choose');
        } elseif ($row->problem !== null) {
            $parts[] = self::problem($row->problem, $row->detail);
        }
        foreach ($row->warnings ?? [] as $warning) {
            $parts[] = Translate::text('entitlements::entitlements.import.warnings.'.$warning);
        }

        return implode(' ; ', $parts);
    }

    /** Le problème d'une ligne, avec son détail (ligne en double, formule, date de fin, abonnement déjà là). */
    public static function problem(string $problem, ?string $detail): string
    {
        $detail ??= '';
        $date = '';
        if ($problem === 'ended' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $detail) === 1) {
            $date = CarbonImmutable::parse($detail)->settings(['locale' => app()->getLocale()])->isoFormat('D MMM YYYY');
        }

        return Translate::text('entitlements::entitlements.import.problems.'.$problem, ['line' => $detail, 'offer' => $detail, 'date' => $date]);
    }
}
