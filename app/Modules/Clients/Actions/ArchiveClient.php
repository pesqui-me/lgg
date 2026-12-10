<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Models\Person;

/**
 * Archive une fiche (client parti, fiche de test). Elle reste consultable et se restaure.
 */
final readonly class ArchiveClient
{
    public function handle(Person $person): void
    {
        $person->delete();
    }
}
