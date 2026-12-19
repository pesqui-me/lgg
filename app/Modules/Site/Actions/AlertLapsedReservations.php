<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Site\Events\ReservationLapsed;
use App\Modules\Site\Models\SiteOrder;
use App\Modules\Site\Queries\Reservations;
use Carbon\CarbonImmutable;

/**
 * Les réservations dont le délai est passé sans que le client soit venu payer : le gérant est
 * prévenu une fois par réservation, pour le rappeler. Rien n'est annulé.
 */
final readonly class AlertLapsedReservations
{
    public function __construct(private Reservations $reservations, private Branches $branches, private ReserveOrder $reserve) {}

    /** Le nombre d'alertes envoyées. */
    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $names = $this->branches->names();
        $sent = 0;
        $open = SiteOrder::query()->withoutGlobalScope('branch')
            ->whereNotNull('reserved_at')->whereNull('paid_at')->whereNull('handled_at')->whereNull('reservation_alerted_at')
            // Le plus long délai possible borne la recherche ; le délai du club se vérifie ensuite.
            ->where('reserved_at', '<=', $now->subHours(Reservations::HOURS_MIN))
            ->get();
        foreach ($open as $order) {
            $until = $this->reservations->until($order);
            if ($until === null || $until->greaterThan($now)) {
                continue;
            }
            $order->reservation_alerted_at = $now;
            $order->save();
            ReservationLapsed::dispatch($order->branch_id, $names[$order->branch_id] ?? '', $order->customer_name, $order->offer_name, $order->code, $this->reserve->until($order, (string) config('app.locale', 'fr')));
            $sent++;
        }

        return $sent;
    }
}
