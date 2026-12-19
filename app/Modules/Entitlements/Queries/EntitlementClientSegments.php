<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Data\FollowUp;
use App\Modules\Entitlements\Models\Entitlement;
use App\Support\Clients\AccessCheck;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\ClientSegment;
use App\Support\Clients\ClientSegments;

/**
 * Les groupes de la liste des clients, calculés à la lecture à partir des droits (règle 7) : le
 * même verdict que l'accueil au scan, pour tous les clients qui ont eu un abonnement.
 */
final readonly class EntitlementClientSegments implements ClientSegments
{
    public function __construct(private ClientAccess $access, private FollowUps $followUps) {}

    public function absent(int $branchId): array
    {
        return array_map(fn (FollowUp $f): int => $f->personId, $this->followUps->absent($branchId));
    }

    public function people(?int $branchId): array
    {
        $segments = array_fill_keys(array_map(fn (ClientSegment $s): string => $s->value, ClientSegment::cases()), []);

        $personIds = $this->holders();

        $checks = $this->access->for($personIds, $branchId);
        $ending = [];
        $lapsed = [];
        foreach ($checks as $personId => $check) {
            // Un client bloqué reste un abonné : il compte avec ses droits (les jours continuent).
            match ($check->rights()) {
                AccessVerdict::Allowed => $segments[ClientSegment::Active->value][] = $personId,
                AccessVerdict::Paused => $segments[ClientSegment::Paused->value][] = $personId,
                default => null,
            };
            if (self::endingSoon($check)) {
                $ending[$personId] = (int) $check->daysLeft;
            }
            if ($check->rights() === AccessVerdict::Expired && $check->daysAgo !== null && $check->daysAgo <= ClientSegment::LAPSED_DAYS) {
                $lapsed[$personId] = $check->daysAgo;
            }
        }
        asort($ending);
        asort($lapsed);
        $segments[ClientSegment::Ending->value] = array_keys($ending);
        $segments[ClientSegment::Lapsed->value] = array_keys($lapsed);

        return $segments;
    }

    public function holders(): array
    {
        return array_values(Entitlement::query()->withoutGlobalScope('branch')
            ->where('kind', '!=', OfferKind::Single->value)
            ->whereNull('cancelled_at')
            ->distinct()
            ->pluck('person_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }

    private static function endingSoon(AccessCheck $check): bool
    {
        // La suite est déjà payée (« Puis Trimestriel, déjà payé ») : rien ne finit vraiment.
        return $check->rights() === AccessVerdict::Allowed
            && $check->daysLeft !== null
            && $check->thenUntil === null
            && $check->daysLeft <= ClientSegment::ENDING_DAYS;
    }
}
