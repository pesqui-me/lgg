<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Enums\ImportRowOutcome;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\EntitlementImport;
use App\Modules\Entitlements\Models\EntitlementImportRow;

/**
 * Plusieurs fiches portent le nom d'une ligne : la direction désigne la bonne (parmi elles
 * seulement), puis la ligne est revérifiée.
 */
final readonly class ChooseImportClient
{
    public function __construct(private AnalyzeEntitlementImport $analyze) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(EntitlementImport $import, EntitlementImportRow $row, int $personId): void
    {
        if ($import->started_at !== null || $row->import_id !== $import->id || $row->outcome !== ImportRowOutcome::Choose || ! in_array($personId, $row->candidates ?? [], true)) {
            throw EntitlementRefused::because('unknown_client');
        }
        $row->forceFill(['person_id' => $personId, 'chosen' => true])->save();
        $this->analyze->handle($import);
    }
}
