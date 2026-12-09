<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

final class LoginRefused extends DomainException
{
    public static function failed(): self
    {
        return new self(Translate::text('identity::auth.login.failed'));
    }

    public static function suspended(): self
    {
        return new self(Translate::text('identity::auth.login.suspended'));
    }

    public static function throttled(int $seconds): self
    {
        return new self(Translate::text('identity::auth.login.throttled', ['seconds' => $seconds]));
    }

    public static function invalidInvitation(): self
    {
        return new self(Translate::text('identity::auth.invitation.invalid'));
    }
}
