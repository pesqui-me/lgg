<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Home\Figure;
use App\Support\Home\FigureSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Chiffre des droits d'accès pour les accueils : les abonnés, c'est-à-dire les clients qui ont un
 * droit valable (actif ou en pause) le dernier jour de la période, vendu par la succursale. Une
 * séance à l'unité ne fait pas un abonné.
 */
final readonly class EntitlementFigures implements FigureSource
{
    public function __construct(private Branches $branches) {}

    public function figures(int $branchId, CarbonImmutable $from, CarbonImmutable $to, bool $flowsOnly = false): array
    {
        if ($flowsOnly) {
            return [];
        }

        $timezone = $this->branches->timezone($branchId) ?? (string) config('app.timezone');
        // Même représentation que les colonnes date : minuit, fuseau de l'application.
        $day = CarbonImmutable::parse($to->subSecond()->setTimezone($timezone)->toDateString(), (string) config('app.timezone'));

        $members = Entitlement::query()->withoutGlobalScope('branch')
            ->with('pauses')
            ->where('branch_id', $branchId)
            ->where('kind', '!=', OfferKind::Single->value)
            ->whereNull('cancelled_at')
            ->whereDate('starts_on', '<=', $day->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('base_ends_on')
                ->orWhereDate('base_ends_on', '>=', $day->toDateString())
                ->orWhereHas('pauses'))
            ->get()
            ->filter(fn (Entitlement $e): bool => in_array($e->statusOn($day), [EntitlementStatus::Active, EntitlementStatus::Paused], true))
            ->pluck('person_id')
            ->unique()
            ->count();

        return [new Figure('entitlements.members', 'entitlements::entitlements.home.figure_members', $members, null, 40, comparable: false)];
    }
}
