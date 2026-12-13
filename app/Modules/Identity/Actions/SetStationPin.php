<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StationLocks;
use Illuminate\Support\Facades\Hash;

/**
 * Chacun choisit son code de poste : 4 à 6 chiffres, ni répétés (1111) ni à la suite (1234).
 * Pour le changer, il faut l'ancien ; s'il est oublié, le gérant l'efface.
 */
final readonly class SetStationPin
{
    public function __construct(private StationLocks $locks) {}

    public function handle(Staff $staff, string $pin, ?string $currentPin = null): void
    {
        if ($staff->station_pin !== null && ($currentPin === null || ! Hash::check($currentPin, $staff->station_pin))) {
            throw StationRefused::because('current_pin');
        }

        if (! self::acceptable($pin)) {
            throw StationRefused::because('weak_pin');
        }

        $staff->forceFill(['station_pin' => $pin, 'station_pin_set_at' => now()])->save();
        $this->locks->clearEverywhere($staff);
    }

    public static function acceptable(string $pin): bool
    {
        if (preg_match('/^\d{4,6}$/', $pin) !== 1) {
            return false;
        }

        $digits = array_map(intval(...), str_split($pin));
        $steps = [];
        for ($i = 1, $n = count($digits); $i < $n; $i++) {
            $steps[] = $digits[$i] - $digits[$i - 1];
        }
        $steps = array_unique($steps);

        // 1111 (pas de 0), 1234 ou 9876 (pas de +1 ou −1 partout) : trop faciles à deviner.
        return ! (count($steps) === 1 && in_array(reset($steps), [0, 1, -1], true));
    }
}
