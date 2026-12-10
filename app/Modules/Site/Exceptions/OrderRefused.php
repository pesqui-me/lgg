<?php

declare(strict_types=1);

namespace App\Modules\Site\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

final class OrderRefused extends DomainException
{
    public static function because(string $reason): self
    {
        return new self(Translate::text('site::site.errors.'.$reason));
    }
}
