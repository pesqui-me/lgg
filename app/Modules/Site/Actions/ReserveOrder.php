<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Site\Events\ReservationPlaced;
use App\Modules\Site\Mail\OrderReceiptMail;
use App\Modules\Site\Models\SiteOrder;
use App\Modules\Site\Queries\Reservations;
use App\Modules\Site\Support\ClubClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/**
 * Une commande devient une réservation : à payer à l'accueil avant la fin du délai du club.
 * L'accueil est prévenu ; le client reçoit le récapitulatif avec son code.
 */
final readonly class ReserveOrder
{
    public function __construct(private Reservations $reservations, private Branches $branches) {}

    public function handle(SiteOrder $order, string $branchName): SiteOrder
    {
        $order->reserved_at = CarbonImmutable::now();
        $order->save();

        ReservationPlaced::dispatch(
            $order->branch_id,
            $branchName,
            $order->customer_name,
            $order->offer_name,
            $order->code,
            $this->until($order, (string) config('app.locale', 'fr')),
        );
        if ($order->customer_email !== '') {
            Mail::to($order->customer_email, $order->customer_name)->locale($order->locale)->send(new OrderReceiptMail($order));
        }

        return $order;
    }

    /** « samedi 21 décembre à 17 h », dans le fuseau du club. */
    public function until(SiteOrder $order, string $locale): string
    {
        $until = $this->reservations->until($order);
        if ($until === null) {
            return '';
        }
        $local = $until->setTimezone($this->branches->timezone($order->branch_id) ?? (string) config('app.timezone'));

        return ClubClock::moment($local, $locale);
    }
}
