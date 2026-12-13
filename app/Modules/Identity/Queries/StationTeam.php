<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Modules\Identity\Data\StationMember;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\Station;
use App\Support\I18n\Translate;

/**
 * L'équipe qui peut ouvrir un poste : les personnes affectées à sa succursale, actives, qui ont
 * choisi leur code de poste. La dernière personne passée sur ce poste vient en premier.
 */
final readonly class StationTeam
{
    public function __construct(private StationLocks $locks) {}

    /**
     * @return list<StationMember>
     */
    public function members(Station $station): array
    {
        $staff = Staff::query()
            ->whereNull('suspended_at')
            ->whereNotNull('station_pin')
            ->whereHas('assignments', fn ($q) => $q->where('branch_id', $station->branch_id))
            ->with(['assignments' => fn ($q) => $q->where('branch_id', $station->branch_id)])
            ->orderBy('name')
            ->get();

        $members = [];
        foreach ($staff as $person) {
            $role = $person->assignments->first()?->role;
            $members[] = new StationMember(
                $person->id,
                $person->name,
                self::shortName($person->name),
                self::firstName($person->name),
                self::initials($person->name),
                $role instanceof Role ? Translate::text('identity::identity.roles.'.$role->value) : '',
                $person->id === $station->last_staff_id,
                $this->locks->isLocked($station->id, $person->id),
            );
        }

        usort($members, fn (StationMember $a, StationMember $b): int => (int) $b->isLast <=> (int) $a->isLast);

        return $members;
    }

    public function canOpen(Station $station, Staff $staff): bool
    {
        return ! $staff->isSuspended()
            && $staff->station_pin !== null
            && $staff->assignments()->where('branch_id', $station->branch_id)->exists();
    }

    public static function firstName(string $name): string
    {
        return (string) (preg_split('/\s+/u', trim($name))[0] ?? $name);
    }

    /** « Aïcha Idrissou » devient « Aïcha I. » : assez pour se reconnaître sur une tuile. */
    public static function shortName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        return count($parts) > 1 ? $parts[0].' '.mb_substr((string) end($parts), 0, 1).'.' : trim($name);
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $first = mb_substr($parts[0] ?? '', 0, 1);
        $last = count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }
}
