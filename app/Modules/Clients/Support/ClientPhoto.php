<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

use App\Modules\Clients\Models\Person;

/**
 * Adresse de la photo d'un client. Elle change à chaque nouvelle photo (paramètre v),
 * ce qui permet au navigateur de la garder en cache sans jamais montrer l'ancienne.
 */
final class ClientPhoto
{
    public static function url(Person $person): ?string
    {
        if ($person->photo_path === null) {
            return null;
        }

        return route('clients.photo', ['client' => $person->public_id, 'v' => $person->photo_at?->getTimestamp() ?? 0]);
    }
}
