<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Events\RoomAlmostFull;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Access\Queries\Room;
use App\Modules\Organization\Contracts\Branches;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * Après une entrée : si la salle a ses places réglées et atteint 90 %, le gérant est prévenu,
 * une fois par heure au plus. Rien n'est bloqué ; l'accueil continue de faire entrer.
 */
final readonly class CheckRoomFill
{
    /** Une seule alerte par salle dans ce délai. */
    public const int QUIET_MINUTES = 60;

    public function __construct(private AccessRules $rules, private Room $room, private Branches $branches) {}

    public function handle(int $branchId): bool
    {
        $capacity = $this->rules->capacity($branchId);
        if ($capacity === 0) {
            return false;
        }
        $inside = count($this->room->inside($branchId));
        if ($inside * 100 < $capacity * AccessRules::FULL_PERCENT || ! Cache::add('access.almost_full.'.$branchId, true, now()->addMinutes(self::QUIET_MINUTES))) {
            return false;
        }
        event(new RoomAlmostFull(
            $branchId,
            $this->branches->names([$branchId])[$branchId] ?? '',
            $inside,
            $capacity,
            Route::has('access.index') ? route('access.index') : '',
        ));

        return true;
    }
}
