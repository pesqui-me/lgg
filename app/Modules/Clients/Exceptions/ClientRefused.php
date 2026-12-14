<?php

declare(strict_types=1);

namespace App\Modules\Clients\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

final class ClientRefused extends DomainException
{
    /** La raison (clé de traduction), pour placer le message sous le bon champ. */
    public string $reason = '';

    public static function because(string $reason): self
    {
        $e = new self(Translate::text('clients::clients.errors.'.$reason));
        $e->reason = $reason;

        return $e;
    }
}
