<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Clients\ClientStatus;
use App\Support\Clients\ClientStatuses;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Le statut d'accès de clients dans une succursale, en une ligne : actif (et les jours restants),
 * en pause, abonné ailleurs, pas encore commencé, ou expiré. Les séances à l'unité ne comptent pas.
 */
final readonly class EntitlementClientStatuses implements ClientStatuses
{
    /** Jours restants à partir desquels la ligne passe en orange. */
    private const int SOON = 2;

    public function __construct(private Branches $branches) {}

    public function for(array $personIds, ?int $branchId): array
    {
        if ($personIds === []) {
            return [];
        }

        $timezone = ($branchId === null ? null : $this->branches->timezone($branchId)) ?? (string) config('app.timezone');
        // Même représentation que les colonnes date : minuit, fuseau de l'application.
        $today = CarbonImmutable::parse(CarbonImmutable::now($timezone)->toDateString(), (string) config('app.timezone'));
        $locale = app()->getLocale();

        $rights = Entitlement::query()->withoutGlobalScope('branch')
            ->with('pauses')
            ->whereIn('person_id', $personIds)
            ->where('kind', '!=', OfferKind::Single->value)
            ->whereNull('cancelled_at')
            ->get()
            ->groupBy('person_id');

        $statuses = [];
        foreach ($rights as $personId => $own) {
            $status = $this->status($own, $branchId, $today, $locale);
            if ($status !== null) {
                $statuses[(int) $personId] = $status;
            }
        }

        return $statuses;
    }

    /** @param Collection<int, Entitlement> $rights */
    private function status(Collection $rights, ?int $branchId, CarbonImmutable $today, string $locale): ?ClientStatus
    {
        $here = $branchId === null ? $rights : $rights->where('branch_id', $branchId);
        $date = fn (CarbonImmutable $d): string => $d->settings(['locale' => $locale])->isoFormat('D MMM YYYY');

        $active = $here->filter(fn (Entitlement $e): bool => $e->statusOn($today) === EntitlementStatus::Active);
        if ($active->isNotEmpty()) {
            if ($active->contains(fn (Entitlement $e): bool => $e->endsOn() === null)) {
                return new ClientStatus(Translate::text('entitlements::entitlements.status_line.active_open'), 'success');
            }
            $ends = $active->map(fn (Entitlement $e): CarbonImmutable => $e->endsOn() ?? $today)->max();
            $days = (int) $today->diffInDays($ends);

            return new ClientStatus(
                trans_choice('entitlements::entitlements.status_line.active', $days, ['count' => $days]),
                $days <= self::SOON ? 'warning' : 'success',
            );
        }

        if ($here->contains(fn (Entitlement $e): bool => $e->statusOn($today) === EntitlementStatus::Paused)) {
            return new ClientStatus(Translate::text('entitlements::entitlements.status_line.paused'), 'warning');
        }

        if ($branchId !== null) {
            $elsewhere = $rights->first(fn (Entitlement $e): bool => in_array($e->statusOn($today), [EntitlementStatus::Active, EntitlementStatus::Paused], true));
            if ($elsewhere !== null) {
                $name = $this->branches->names([$elsewhere->branch_id])[$elsewhere->branch_id] ?? '';

                return new ClientStatus(Translate::text('entitlements::entitlements.status_line.elsewhere', ['branch' => $name]), 'warning');
            }
        }

        $next = $here->filter(fn (Entitlement $e): bool => $e->statusOn($today) === EntitlementStatus::Scheduled)->sortBy('starts_on')->first();
        if ($next !== null) {
            return new ClientStatus(Translate::text('entitlements::entitlements.status_line.scheduled', ['date' => $date($next->starts_on)]), 'neutral');
        }

        $ended = $here->map(fn (Entitlement $e): ?CarbonImmutable => $e->endsOn())->filter()->max();
        if ($ended instanceof CarbonImmutable) {
            return new ClientStatus(Translate::text('entitlements::entitlements.status_line.expired', ['date' => $date($ended)]), 'danger');
        }

        return null;
    }
}
