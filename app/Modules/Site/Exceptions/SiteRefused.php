<?php

declare(strict_types=1);

namespace App\Modules\Site\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

final class SiteRefused extends DomainException
{
    /**
     * @param  array<string, int|string>  $replace
     */
    public static function because(string $reason, array $replace = []): self
    {
        return new self(Translate::text('site::site.errors.'.$reason, $replace));
    }
}
