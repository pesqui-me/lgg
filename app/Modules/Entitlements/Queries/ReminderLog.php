<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Entitlements\Enums\ReminderKind;
use App\Modules\Entitlements\Enums\ReminderStatus;
use App\Modules\Entitlements\Models\EntitlementReminder;
use Illuminate\Support\Collection;

/**
 * Ce que les rappels automatiques ont fait : pour Relances (« e-mail parti hier », « pas
 * d'e-mail ») et le bilan de la semaine.
 */
final readonly class ReminderLog
{
    /** Un rappel plus ancien ne dit plus rien d'utile à l'accueil. */
    public const int RECENT_DAYS = 10;

    public const int WEEK_DAYS = 7;

    /** Statuts qui parlent à l'accueil. */
    private const array SHOWN = [ReminderStatus::Queued, ReminderStatus::Sent, ReminderStatus::NoEmail, ReminderStatus::Failed];

    /**
     * Le dernier rappel de chaque droit, ces 10 derniers jours.
     *
     * @param  list<int>  $entitlementIds
     * @return Collection<int, EntitlementReminder> par droit
     */
    public function latest(array $entitlementIds): Collection
    {
        if ($entitlementIds === []) {
            return new Collection;
        }

        return EntitlementReminder::query()->withoutGlobalScope('branch')
            ->whereIn('entitlement_id', $entitlementIds)
            ->whereIn('status', array_map(fn (ReminderStatus $s): string => $s->value, self::SHOWN))
            ->where('created_at', '>=', now()->subDays(self::RECENT_DAYS))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->keyBy('entitlement_id');
    }

    /**
     * Partis seuls ces 7 derniers jours, par groupe, et clients sans e-mail.
     *
     * @return array{ends: int, pauses: int, passes: int, no_email: int, total: int}
     */
    public function week(int $branchId): array
    {
        $counts = ['ends' => 0, 'pauses' => 0, 'passes' => 0, 'no_email' => 0, 'total' => 0];
        EntitlementReminder::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->where('created_at', '>=', now()->subDays(self::WEEK_DAYS))
            ->whereIn('status', [ReminderStatus::Sent->value, ReminderStatus::Queued->value, ReminderStatus::NoEmail->value])
            ->get(['kind', 'status', 'person_id'])
            ->each(function (EntitlementReminder $r) use (&$counts): void {
                if ($r->status === ReminderStatus::NoEmail) {
                    $counts['no_email']++;

                    return;
                }
                $group = match ($r->kind) {
                    ReminderKind::PauseEnds => 'pauses',
                    ReminderKind::PassLow => 'passes',
                    default => 'ends',
                };
                $counts[$group]++;
                $counts['total']++;
            });

        return $counts;
    }
}
