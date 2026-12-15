<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
 * @property-read Collection<int, EntitlementEntry> $entries
 * @property-read Collection<int, EntitlementGift> $gifts
 * @property-read EntitlementTransfer|null $transferOut
 * @property-read EntitlementTransfer|null $transferIn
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
     * Les entrées en salle permises par ce droit, dans toutes les succursales.
     *
     * @return HasMany<EntitlementEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(EntitlementEntry::class)->withoutGlobalScope('branch');
    }

    /**
     * Les jours offerts (accordés, demandés, refusés) sur ce droit.
     *
     * @return HasMany<EntitlementGift, $this>
     */
    public function gifts(): HasMany
    {
        return $this->hasMany(EntitlementGift::class)->withoutGlobalScope('branch')->orderBy('id');
    }

    /**
     * Les jours rendus par les fermetures exceptionnelles de la salle.
     *
     * @return HasMany<BranchClosureRight, $this>
     */
    public function closureRights(): HasMany
    {
        return $this->hasMany(BranchClosureRight::class)->withoutGlobalScope('branch')
            ->whereHas('closure', fn (Builder $q) => $q->whereNull('cancelled_at'))
            ->orderBy('id');
    }

    /**
     * Transféré par la direction : à qui, et ce qui restait.
     *
     * @return HasOne<EntitlementTransfer, $this>
     */
    public function transferOut(): HasOne
    {
        return $this->hasOne(EntitlementTransfer::class, 'from_entitlement_id')->withoutGlobalScope('branch');
    }

    /**
     * Reçu d'un transfert : de qui, et pourquoi.
     *
     * @return HasOne<EntitlementTransfer, $this>
     */
    public function transferIn(): HasOne
    {
        return $this->hasOne(EntitlementTransfer::class, 'to_entitlement_id')->withoutGlobalScope('branch');
    }

    /** Jours de fermeture rendus (ils sont dans base_ends_on). */
    public function closureDays(): int
    {
        return (int) $this->closureRights->sum('days');
    }

    /** Jours offerts déjà ajoutés à la fin (ils sont dans base_ends_on). */
    public function giftedDays(): int
    {
        return (int) $this->gifts->filter(fn (EntitlementGift $g): bool => $g->granted_on !== null)->sum('days');
    }

    /** Un carnet ou une séance : chaque entrée compte une séance. */
    public function countsSessions(): bool
    {
        return $this->kind === OfferKind::Pass || $this->kind === OfferKind::Single;
    }

    /** Séances achetées : celles du carnet, une seule pour une séance à l'unité. */
    public function sessionsBought(): ?int
    {
        return match ($this->kind) {
            OfferKind::Pass => $this->sessions_total,
            OfferKind::Single => $this->sessions_total ?? 1,
            default => null,
        };
    }

    /**
     * Séances déjà comptées (entrées non annulées). Lues dans « sessions_used » quand la requête
     * les a comptées d'avance (withSessionsUsed), sinon comptées ici.
     */
    public function sessionsUsed(): int
    {
        if (array_key_exists('sessions_used', $this->attributes)) {
            return (int) $this->attributes['sessions_used'];
        }

        return $this->entries()->getQuery()->where('counted', true)->whereNull('undone_at')->count();
    }

    /** Séances restantes ; null pour un abonnement (entrées sans limite). */
    public function sessionsLeft(): ?int
    {
        $bought = $this->sessionsBought();

        return $bought === null ? null : max(0, $bought - $this->sessionsUsed());
    }

    /** Un carnet (ou une séance) dont toutes les séances sont utilisées. */
    public function isExhausted(): bool
    {
        return $this->sessionsLeft() === 0;
    }

    /**
     * Compte d'avance les séances utilisées de chaque droit (attribut sessions_used).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function withSessionsUsed(Builder $query): Builder
    {
        return $query->withCount(['entries as sessions_used' => fn (Builder $q) => $q->where('counted', true)->whereNull('undone_at')]);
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
