<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

final class StaffActionRefused extends DomainException
{
    public static function emailTaken(string $email): self
    {
        return self::make('email_taken', ['email' => $email]);
    }

    public static function branchRequired(): self
    {
        return self::make('branch_required');
    }

    public static function organizationRoleHasNoBranch(): self
    {
        return self::make('organization_role_has_no_branch');
    }

    public static function unknownBranch(int $branchId): self
    {
        return self::make('unknown_branch', ['branch' => $branchId]);
    }

    public static function notAllowed(): self
    {
        return self::make('not_allowed');
    }

    public static function lastOwner(): self
    {
        return self::make('last_owner');
    }

    public static function onSelf(): self
    {
        return self::make('self');
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function make(string $key, array $replace = []): self
    {
        return new self(Translate::text('identity::identity.errors.'.$key, $replace));
    }
}
