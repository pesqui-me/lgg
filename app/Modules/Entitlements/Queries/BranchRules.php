<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Entitlements\Data\PauseRules;
use App\Modules\Organization\Contracts\Settings;

/**
 * Les règles des abonnements d'une succursale, fixées par la direction (Réglages › Abonnements) :
 * pauses (dont les demandes depuis le téléphone) et préventes.
 */
final readonly class BranchRules
{
    public const string MIN = 'entitlements.pause_min_days';

    public const string MAX = 'entitlements.pause_max_days';

    public const string ONE_PER_MONTH = 'entitlements.pause_one_per_month';

    public const string MEDICAL = 'entitlements.pause_medical';

    public const string MEDICAL_MAX = 'entitlements.pause_medical_max_days';

    /** Le client demande sa pause depuis son téléphone (« Mon abonnement »). */
    public const string PHONE_REQUESTS = 'entitlements.pause_phone_requests';

    /** Une prévente commence au plus tard dans tant de jours (sauf « à la suite »). */
    public const string PRESALE = 'entitlements.presale_max_days';

    /** Bornes communes de toutes ces durées, en jours. */
    public const int LIMIT = 365;

    public function __construct(private Settings $settings) {}

    public function pause(int $branchId): PauseRules
    {
        $min = max(1, (int) $this->settings->get(self::MIN, $branchId));
        $max = max($min, (int) $this->settings->get(self::MAX, $branchId));

        return new PauseRules(
            $min,
            $max,
            (bool) $this->settings->get(self::ONE_PER_MONTH, $branchId),
            (bool) $this->settings->get(self::MEDICAL, $branchId),
            max($max, (int) $this->settings->get(self::MEDICAL_MAX, $branchId)),
            (bool) $this->settings->get(self::PHONE_REQUESTS, $branchId),
        );
    }

    public function presaleDays(int $branchId): int
    {
        return max(1, (int) $this->settings->get(self::PRESALE, $branchId));
    }
}
