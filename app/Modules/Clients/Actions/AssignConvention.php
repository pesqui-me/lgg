<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Convention;
use App\Modules\Clients\Models\Person;

/**
 * Rattache un client à une convention (avec son matricule s'il y en a un), ou l'en détache.
 * Une convention terminée ne peut plus recevoir de nouveaux membres.
 */
final readonly class AssignConvention
{
    public function handle(Person $person, ?Convention $convention, ?string $reference = null): Person
    {
        if ($convention !== null && $convention->isArchived() && $person->convention_id !== $convention->id) {
            throw ClientRefused::because('convention_archived');
        }
        $reference = trim((string) $reference);
        if (mb_strlen($reference) > 40) {
            throw ClientRefused::because('convention_reference_too_long');
        }
        $person->forceFill([
            'convention_id' => $convention?->id,
            'convention_ref' => $convention === null || $reference === '' ? null : $reference,
        ])->save();

        return $person;
    }
}
