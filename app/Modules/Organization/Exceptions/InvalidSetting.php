<?php

declare(strict_types=1);

namespace App\Modules\Organization\Exceptions;

use App\Modules\Organization\Enums\SettingScope;
use App\Support\I18n\Translate;
use DomainException;

final class InvalidSetting extends DomainException
{
    public static function unknown(string $key): self
    {
        return new self(Translate::text('organization::organization.errors.setting_unknown', ['key' => $key]));
    }

    public static function value(string $key): self
    {
        return new self(Translate::text('organization::organization.errors.setting_value', ['key' => $key]));
    }

    public static function scope(string $key, SettingScope $scope): self
    {
        return new self(Translate::text('organization::organization.errors.setting_scope', [
            'key' => $key,
            'scope' => Translate::text('organization::organization.scopes.'.$scope->value),
        ]));
    }

    public static function missingScopeId(SettingScope $scope): self
    {
        return new self(Translate::text('organization::organization.errors.setting_scope_id', [
            'scope' => Translate::text('organization::organization.scopes.'.$scope->value),
        ]));
    }

    /** Erreur de développement (deux modules déclarent la même clé) : non traduite. */
    public static function alreadyDeclared(string $key): self
    {
        return new self("Setting [{$key}] is already declared.");
    }
}
