<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;

/**
 * Pour la page des postes : les personnes dont l'acteur gère le code de poste (gérant : la
 * caisse, l'accueil et les coachs de ses succursales), avec l'état de leur code.
 */
final readonly class StationTeamStatus
{
    public function __construct(private StaffAccess $access, private StationLocks $locks) {}

    /**
     * @return list<array{staff: Staff, role: Role, branch_id: int, has_pin: bool, locked: bool}>
     */
    public function forActor(Staff $actor, ?int $branchId): array
    {
        $visible = $this->access->branchIds($actor);
        $people = Staff::query()
            ->whereNull('suspended_at')
            ->whereHas('assignments', function ($q) use ($branchId, $visible): void {
                $q->whereNotNull('branch_id');
                if ($branchId !== null) {
                    $q->where('branch_id', $branchId);
                } elseif ($visible !== null) {
                    $q->whereIn('branch_id', $visible);
                }
            })
            ->with('assignments')
            ->orderBy('name')
            ->get();

        $rows = [];
        foreach ($people as $person) {
            if (! $this->access->canManagePerson($actor, $person)) {
                continue;
            }
            $assignment = $person->assignments->first(fn ($a): bool => $a->branch_id !== null && ($branchId === null || $a->branch_id === $branchId));
            if ($assignment === null || $assignment->branch_id === null) {
                continue;
            }
            $rows[] = [
                'staff' => $person,
                'role' => $assignment->role,
                'branch_id' => $assignment->branch_id,
                'has_pin' => $person->station_pin !== null,
                'locked' => $this->locks->isLockedAnywhere($person),
            ];
        }

        return $rows;
    }
}
