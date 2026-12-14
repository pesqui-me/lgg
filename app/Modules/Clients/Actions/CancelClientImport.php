<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Enums\ImportOutcome;
use App\Modules\Clients\Models\ClientImport;
use Carbon\CarbonImmutable;

/**
 * Abandonne un import. Avant le début, tout est effacé (rien n'a été créé). Commencé, l'import
 * s'arrête : les fiches déjà créées restent, les lignes restantes passent au rapport.
 */
final readonly class CancelClientImport
{
    public function handle(ClientImport $import): void
    {
        if ($import->started_at === null) {
            $import->delete();

            return;
        }
        if ($import->finished_at !== null) {
            return;
        }

        $import->rows()
            ->whereIn('outcome', [ImportOutcome::Ready->value, ImportOutcome::Duplicate->value])
            ->update(['outcome' => ImportOutcome::Skipped->value, 'problem' => 'stopped']);
        $import->forceFill(['finished_at' => CarbonImmutable::now()])->save();
    }
}
