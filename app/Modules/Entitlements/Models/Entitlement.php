<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Droit d'accès d'un client : abonnement, carnet ou séance, éventuellement à venir (prévente)
 * ou en pause. Le statut se calcule à une date donnée.
 *
 * @property int $id
 * @property string $public_id
 * @property int $person_id
 * @property int $branch_id
 * @property int|null $offer_id
 * @property string $offer_code
 * @property string $offer_name
 * @property OfferKind $kind
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $base_ends_on
 * @property int|null $sessions_total
 * @property bool $all_branches
 * @property bool|null $pausable
 * @property EntitlementSource $source
 * @property string|null $source_ref
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int|null $cancelled_by
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, EntitlementPause> $pauses
 */
final class Entitlement extends Model
{
    use BelongsToBranch;
    use HasUlids;

    protected $table = 'entitlements';

    protected $fillable = [
        'person_id', 'branch_id', 'offer_id', 'offer_code', 'offer_name', 'kind', 'starts_on', 'base_ends_on',
        'sessions_total', 'all_branches', 'pausable', 'source', 'source_ref', 'created_by',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return HasMany<EntitlementPause, $this>
     */
    public function pauses(): HasMany
    {
        return $this->hasMany(EntitlementPause::class)->orderBy('starts_on');
    }

    /**
     * @return HasMany<EntitlementEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(EntitlementEvent::class)->orderByDesc('id');
    }

    /**
     * Un abonnement avec une date de fin, si l'offre vendue permettait la pause. Les droits
     * vendus avant la règle par offre (pausable vide) suivent l'ancienne règle : abonnements.
     */
    public function isPausable(): bool
    {
        return $this->kind === OfferKind::Membership
            && $this->base_ends_on !== null
            && ($this->pausable ?? true);
    }

    public function pausedDays(): int
    {
        return (int) $this->pauses->sum(fn (EntitlementPause $p): int => $p->days());
    }

    /** Dernier jour valable, pauses comprises ; null = sans date de fin. */
    public function endsOn(): ?CarbonImmutable
    {
        return $this->base_ends_on?->addDays($this->pausedDays());
    }

    public function pauseOn(CarbonImmutable $day): ?EntitlementPause
    {
        return $this->pauses->first(fn (EntitlementPause $p): bool => $day->betweenIncluded($p->starts_on, $p->ends_on));
    }

    public function statusOn(CarbonImmutable $day): EntitlementStatus
    {
        $day = $day->startOfDay();
        $ends = $this->endsOn();

        return match (true) {
            $this->cancelled_at !== null => EntitlementStatus::Cancelled,
            $day->lt($this->starts_on) => EntitlementStatus::Scheduled,
            $ends !== null && $day->gt($ends) => EntitlementStatus::Expired,
            $this->pauseOn($day) !== null => EntitlementStatus::Paused,
            default => EntitlementStatus::Active,
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => OfferKind::class,
            'source' => EntitlementSource::class,
            'starts_on' => 'immutable_date',
            'base_ends_on' => 'immutable_date',
            'cancelled_at' => 'immutable_datetime',
            'all_branches' => 'boolean',
            'pausable' => 'boolean',
            'sessions_total' => 'integer',
        ];
    }
}
