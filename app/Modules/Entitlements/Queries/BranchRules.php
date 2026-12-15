<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Entitlements\Data\PauseRules;
use App\Modules\Entitlements\Enums\ReminderKind;
use App\Modules\Organization\Contracts\Settings;

/**
 * Les règles des abonnements d'une succursale, fixées par la direction (Réglages › Abonnements) :
 * pauses (dont les demandes depuis le téléphone), renouvellement en ligne, préventes et jours
 * que le gérant offre seul.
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

    /** Le client renouvelle son abonnement en ligne depuis son téléphone, à la suite. */
    public const string RENEW_ONLINE = 'entitlements.renew_online';

    /** Une prévente commence au plus tard dans tant de jours (sauf « à la suite »). */
    public const string PRESALE = 'entitlements.presale_max_days';

    /** Jours qu'un gérant offre seul, par client et par mois civil ; au-delà, la direction décide. */
    public const string GIFT_MAX = 'entitlements.gift_max_days';

    /** Bornes communes de toutes ces durées, en jours. */
    public const int LIMIT = 365;

    /** Au plus, ce que la direction peut laisser offrir au gérant seul, par mois. */
    public const int GIFT_LIMIT = 30;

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

    public function renewOnline(int $branchId): bool
    {
        return (bool) $this->settings->get(self::RENEW_ONLINE, $branchId);
    }

    /** Le client reçoit-il ce rappel automatique dans cette succursale ? */
    public function reminds(ReminderKind $kind, int $branchId): bool
    {
        return (bool) $this->settings->get($kind->setting(), $branchId);
    }

    /**
     * @return array<string, bool> par moment (ReminderKind::value)
     */
    public function reminders(int $branchId): array
    {
        $on = [];
        foreach (ReminderKind::cases() as $kind) {
            $on[$kind->value] = $this->reminds($kind, $branchId);
        }

        return $on;
    }

    public function presaleDays(int $branchId): int
    {
        return max(1, (int) $this->settings->get(self::PRESALE, $branchId));
    }

    /** Jours qu'un gérant offre seul à un client dans le mois (0 = tout passe par la direction). */
    public function giftMax(int $branchId): int
    {
        return max(0, min(self::GIFT_LIMIT, (int) $this->settings->get(self::GIFT_MAX, $branchId)));
    }
}
