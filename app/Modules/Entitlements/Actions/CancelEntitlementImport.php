<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Enums\ImportRowOutcome;
use App\Modules\Entitlements\Models\EntitlementImport;
use Carbon\CarbonImmutable;

/**
 * Abandonne un import. Avant le début, tout est effacé (rien n'a été créé). Commencé, l'import
 * s'arrête : les abonnements déjà repris restent, les lignes restantes passent au rapport.
 */
final readonly class CancelEntitlementImport
{
    public function handle(EntitlementImport $import): void
    {
        if ($import->started_at === null) {
            $import->delete();

            return;
        }
        if ($import->finished_at !== null) {
            return;
        }

        $import->rows()->where('outcome', ImportRowOutcome::Ready->value)
            ->update(['outcome' => ImportRowOutcome::Ignored->value, 'problem' => 'stopped']);
        $import->forceFill(['finished_at' => CarbonImmutable::now()])->save();
    }
}
