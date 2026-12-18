<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\Guest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Un invité noté par erreur : sa venue et son entrée au journal sont annulées (barrées, jamais
 * effacées), et il ne compte plus dans les invités du mois. Sa fiche client reste.
 */
final readonly class CancelGuest
{
    public function handle(Guest $guest, ?int $by = null): Guest
    {
        if ($guest->isCancelled()) {
            throw AccessRefused::because('guest_already_cancelled');
        }

        return DB::transaction(function () use ($guest, $by): Guest {
            $now = CarbonImmutable::now();
            $guest->forceFill(['cancelled_at' => $now, 'cancelled_by' => $by])->save();
            $guest->passage?->forceFill(['cancelled_at' => $now, 'cancelled_by' => $by])->save();

            return $guest;
        });
    }
}
