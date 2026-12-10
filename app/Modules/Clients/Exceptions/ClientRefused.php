<?php

declare(strict_types=1);

namespace App\Modules\Clients\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

final class ClientRefused extends DomainException
{
    public static function because(string $reason): self
    {
        return new self(Translate::text('clients::clients.errors.'.$reason));
    }
}
