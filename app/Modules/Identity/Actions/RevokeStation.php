<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\Station;
use App\Modules\Identity\Queries\StaffAccess;

/**
 * Retire un poste : son cookie ne vaut plus rien, la session ouverte dessus se ferme à la
 * requête suivante.
 */
final readonly class RevokeStation
{
    public function __construct(private StaffAccess $access) {}

    public function handle(Staff $actor, Station $station): void
    {
        if (! $this->access->allows($actor, Permission::IdentityManageStations, $station->branch_id)) {
            throw StationRefused::because('not_allowed');
        }

        if ($station->revoked_at === null) {
            $station->forceFill(['revoked_at' => now()])->save();
        }
    }
}
