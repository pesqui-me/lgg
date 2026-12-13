<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\Station;
use App\Modules\Identity\Queries\StationLocks;
use App\Modules\Identity\Queries\StationTeam;
use Illuminate\Support\Facades\Hash;

/**
 * Vérifie le code de poste de la personne choisie à l'écran verrouillé. N'ouvre pas la
 * session : l'écran s'en charge (comme AttemptLogin pour la connexion par e-mail).
 */
final readonly class OpenStation
{
    public function __construct(private StationTeam $team, private StationLocks $locks) {}

    public function handle(Station $station, int $staffId, string $pin): Staff
    {
        if ($station->isRevoked()) {
            throw StationRefused::because('revoked');
        }

        $staff = Staff::query()->find($staffId);
        if ($staff === null || ! $this->team->canOpen($station, $staff)) {
            throw StationRefused::because('not_in_team');
        }

        if ($this->locks->isLocked($station->id, $staff->id)) {
            throw StationRefused::because('locked', ['minutes' => (int) ceil($this->locks->secondsLeft($station->id, $staff->id) / 60)]);
        }

        if (! Hash::check($pin, (string) $staff->station_pin)) {
            $left = $this->locks->hit($station->id, $staff->id);

            throw $left === 0
                ? StationRefused::because('locked', ['minutes' => (int) ceil(StationLocks::LOCK_SECONDS / 60)])
                : StationRefused::because('wrong_pin', ['count' => $left]);
        }

        $this->locks->clear($station->id, $staff->id);
        $station->forceFill(['last_staff_id' => $staff->id, 'last_used_at' => now()])->save();

        return $staff;
    }
}
