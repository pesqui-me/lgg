<?php

declare(strict_types=1);

namespace App\Modules\Site\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

final class ImageRefused extends DomainException
{
    /**
     * @param  array<string, int|string>  $replace
     */
    public static function because(string $reason, array $replace = []): self
    {
        return new self(Translate::text('site::site.images.errors.'.$reason, $replace));
    }
}
