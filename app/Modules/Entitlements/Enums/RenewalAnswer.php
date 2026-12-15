<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

use App\Support\I18n\Translate;

/**
 * Ce qu'un client relancé a répondu. Chaque réponse a ses précisions : quand il renouvelle, ou
 * pourquoi il ne renouvelle pas ; « à rappeler » porte un jour.
 */
enum RenewalAnswer: string
{
    case WillRenew = 'will_renew';
    case CallBack = 'call_back';
    case NotRenewing = 'not_renewing';

    /** Quand il renouvelle. */
    public const array WHEN = ['today', 'this_week', 'online'];

    /** Pourquoi il ne renouvelle pas. */
    public const array REASONS = ['price', 'hours', 'moving', 'health', 'stopped', 'other'];

    /**
     * Les précisions possibles ; vide pour « à rappeler » (un jour, pas un mot).
     *
     * @return list<string>
     */
    public function details(): array
    {
        return match ($this) {
            self::WillRenew => self::WHEN,
            self::NotRenewing => self::REASONS,
            self::CallBack => [],
        };
    }

    public function label(): string
    {
        return Translate::text('entitlements::entitlements.renewals.answers.'.$this->value);
    }

    public function detailLabel(string $detail): string
    {
        return Translate::text('entitlements::entitlements.renewals.details.'.$detail);
    }
}
