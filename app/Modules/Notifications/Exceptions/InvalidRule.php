<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

final class InvalidRule extends DomainException
{
    public static function unknown(string $code): self
    {
        return new self(Translate::text('notifications::notifications.errors.unknown_rule', ['code' => $code]));
    }

    public static function mandatory(string $code): self
    {
        return new self(Translate::text('notifications::notifications.errors.mandatory', ['code' => $code]));
    }

    /**
     * @param  list<string>  $fields
     */
    public static function fields(string $code, array $fields): self
    {
        return new self(Translate::text('notifications::notifications.errors.fields', [
            'code' => $code,
            'fields' => implode(', ', $fields),
        ]));
    }
}
