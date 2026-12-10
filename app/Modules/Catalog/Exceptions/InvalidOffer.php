<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

/**
 * Offre ou prix refusé. Le message est traduit et peut être montré tel quel.
 */
final class InvalidOffer extends DomainException
{
    public function __construct(string $message, public readonly string $field)
    {
        parent::__construct($message);
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function because(string $reason, string $field, array $replace = []): self
    {
        return new self(Translate::text('catalog::catalog.errors.'.$reason, $replace), $field);
    }
}
