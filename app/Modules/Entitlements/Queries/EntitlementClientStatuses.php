<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Support\Clients\AccessCheck;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\ClientStatus;
use App\Support\Clients\ClientStatuses;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;

/**
 * Le statut d'accès de clients dans une succursale, en une ligne : actif (et les jours restants),
 * en pause, abonné ailleurs, pas encore commencé, ou expiré. Les séances à l'unité ne comptent pas.
 */
final readonly class EntitlementClientStatuses implements ClientStatuses
{
    /** Jours restants à partir desquels la ligne passe en orange. */
    private const int SOON = 2;

    public function __construct(private ClientAccess $access) {}

    public function for(array $personIds, ?int $branchId): array
    {
        $statuses = [];
        foreach ($this->access->for($personIds, $branchId) as $personId => $check) {
            $status = self::line($check);
            if ($status !== null) {
                $statuses[$personId] = $status;
            }
        }

        return $statuses;
    }

    private static function line(AccessCheck $check): ?ClientStatus
    {
        $date = fn (?CarbonImmutable $d): string => $d?->settings(['locale' => app()->getLocale()])->isoFormat('D MMM YYYY') ?? '';

        return match ($check->verdict) {
            AccessVerdict::Blocked => new ClientStatus(Translate::text('entitlements::entitlements.status_line.blocked', ['reason' => (string) $check->block?->reason]), 'danger'),
            AccessVerdict::Allowed => $check->single
                ? new ClientStatus(Translate::text('entitlements::entitlements.status_line.single'), 'success')
                : ($check->sessionsLeft !== null
                ? new ClientStatus(
                    trans_choice('entitlements::entitlements.status_line.sessions', $check->sessionsLeft, ['count' => $check->sessionsLeft]),
                    $check->sessionsLeft <= self::SOON ? 'warning' : 'success',
                )
                : ($check->daysLeft === null
                ? new ClientStatus(Translate::text('entitlements::entitlements.status_line.active_open'), 'success')
                : new ClientStatus(
                    trans_choice('entitlements::entitlements.status_line.active', $check->daysLeft, ['count' => $check->daysLeft]),
                    $check->daysLeft <= self::SOON ? 'warning' : 'success',
                ))),
            AccessVerdict::OffHours => new ClientStatus(Translate::text('entitlements::entitlements.status_line.off_hours', ['hours' => (string) $check->hours]), 'warning'),
            AccessVerdict::Exhausted => new ClientStatus(Translate::text('entitlements::entitlements.status_line.exhausted'), 'danger'),
            AccessVerdict::Paused => new ClientStatus(Translate::text('entitlements::entitlements.status_line.paused'), 'warning'),
            AccessVerdict::Elsewhere => new ClientStatus(Translate::text('entitlements::entitlements.status_line.elsewhere', ['branch' => (string) $check->elsewhere]), 'warning'),
            AccessVerdict::Scheduled => new ClientStatus(Translate::text('entitlements::entitlements.status_line.scheduled', ['date' => $date($check->startsOn)]), 'neutral'),
            AccessVerdict::Expired => new ClientStatus(Translate::text('entitlements::entitlements.status_line.expired', ['date' => $date($check->endsOn)]), 'danger'),
            AccessVerdict::None => null,
        };
    }
}
