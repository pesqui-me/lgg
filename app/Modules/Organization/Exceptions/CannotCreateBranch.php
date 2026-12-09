<?php

declare(strict_types=1);

namespace App\Modules\Organization\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

final class CannotCreateBranch extends DomainException
{
    public static function codeTaken(string $code): self
    {
        return new self(Translate::text('organization::organization.errors.branch_code_taken', ['code' => $code]));
    }

    public static function invalidTimezone(string $timezone): self
    {
        return new self(Translate::text('organization::organization.errors.branch_timezone', ['timezone' => $timezone]));
    }

    public static function licenceLimit(int $max): self
    {
        return new self(Translate::text('organization::organization.errors.branch_licence_limit', ['max' => $max]));
    }
}
