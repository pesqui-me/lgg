<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Person;

/**
 * Restaure une fiche archivée. Un doublon fusionné ne se restaure pas.
 */
final readonly class RestoreClient
{
    public function handle(Person $person): void
    {
        if ($person->merged_into_id !== null) {
            throw ClientRefused::because('merged');
        }
        // Une fiche effacée n'a plus rien à remettre en service.
        if ($person->isErased()) {
            throw ClientRefused::because('erased');
        }
        $person->restore();
    }
}
