<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

final class EntitlementRefused extends DomainException
{
    /**
     * @param  array<string, int|string>  $replace
     */
    public static function because(string $reason, array $replace = []): self
    {
        // Une date abrégée en fin de phrase (« 26 déc. ») ne garde qu'un point.
        return new self(self::oneDot(Translate::text('entitlements::entitlements.errors.'.$reason, $replace)));
    }

    public static function oneDot(string $text): string
    {
        return preg_replace('/(?<=\p{L})\.\.(?!\.)/u', '.', $text) ?? $text;
    }
}
