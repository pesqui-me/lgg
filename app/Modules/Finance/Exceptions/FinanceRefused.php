<?php

declare(strict_types=1);

namespace App\Modules\Finance\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

/** Une demande refusée sur la trésorerie, avec la phrase à montrer et le champ en cause. */
final class FinanceRefused extends DomainException
{
    public string $field = '';

    /**
     * @param  array<string, int|string>  $replace
     */
    public static function because(string $reason, string $field = '', array $replace = []): self
    {
        $e = new self(Translate::text('finance::finance.errors.'.$reason, $replace));
        $e->field = $field;

        return $e;
    }
}
