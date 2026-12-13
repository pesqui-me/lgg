<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use App\Modules\Identity\Queries\StationLocks;

/**
 * Débloque tout de suite une personne bloquée après 5 codes faux (sans attendre 5 minutes).
 */
final readonly class UnlockStationProfile
{
    public function __construct(private StaffAccess $access, private StationLocks $locks) {}

    public function handle(Staff $actor, Staff $target): void
    {
        if (! $this->access->canManagePerson($actor, $target)) {
            throw StationRefused::because('not_allowed');
        }

        $this->locks->clearEverywhere($target);
    }
}
