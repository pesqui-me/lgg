<?php

declare(strict_types=1);

namespace App\Modules\Sales\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

final class SaleRefused extends DomainException
{
    /**
     * @param  array<string, int|string>  $replace
     */
    public static function because(string $reason, array $replace = []): self
    {
        return new self(Translate::text('sales::sales.errors.'.$reason, $replace));
    }
}
