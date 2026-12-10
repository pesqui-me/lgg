<?php

declare(strict_types=1);

namespace App\Modules\Payments\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

/**
 * Demande refusée avant d'aller chez le fournisseur. Le message est traduit.
 */
final class PaymentRefused extends DomainException
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function because(string $reason, array $replace = []): self
    {
        return new self(Translate::text('payments::payments.errors.'.$reason, $replace));
    }
}
