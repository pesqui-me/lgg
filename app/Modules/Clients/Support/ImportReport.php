<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

use App\Modules\Clients\Models\ClientImportRow;
use App\Support\I18n\Translate;

/** Texte lisible de ce qui est arrivé à une ligne : la raison, puis les valeurs écartées. */
final class ImportReport
{
    public static function reasons(ClientImportRow $row): string
    {
        $parts = [];
        if ($row->problem !== null) {
            $parts[] = Translate::text('clients::clients.import.problems.'.$row->problem, ['line' => (string) $row->detail]);
        }
        foreach ($row->warnings ?? [] as $warning) {
            $parts[] = Translate::text('clients::clients.import.warnings.'.$warning);
        }

        return implode(' ; ', $parts);
    }
}
