<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use App\Modules\Identity\Queries\StationLocks;

/**
 * Code de poste oublié : le gérant l'efface en un clic. La personne se connecte une fois avec
 * son e-mail pour en choisir un nouveau.
 */
final readonly class ResetStationPin
{
    public function __construct(private StaffAccess $access, private StationLocks $locks) {}

    public function handle(Staff $actor, Staff $target): void
    {
        if (! $this->access->canManagePerson($actor, $target)) {
            throw StationRefused::because('not_allowed');
        }

        $target->forceFill(['station_pin' => null, 'station_pin_set_at' => null])->save();
        $this->locks->clearEverywhere($target);
    }
}
