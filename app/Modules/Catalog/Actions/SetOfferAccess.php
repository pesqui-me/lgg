<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\OfferAccess;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use Illuminate\Support\Facades\DB;

/**
 * Ce qu'une formule donne à la porte (Réglages › Accès, direction) : ses heures d'accès, ses
 * visites par mois dans une autre salle et ses invités inclus par mois. Les droits déjà vendus suivent le nouveau réglage dès
 * le prochain passage. L'historique de l'offre note le changement.
 */
final readonly class SetOfferAccess
{
    public function __construct(private RecordOfferEvent $history) {}

    /**
     * @param  list<array{days: list<int>, from: string, to: string}>  $slots
     *
     * @throws InvalidOffer
     */
    public function handle(Offer $offer, array $slots, int $visits, ?int $by = null, int $guests = 0): Offer
    {
        if ($offer->trashed()) {
            throw InvalidOffer::because('access_archived', 'access');
        }
        if ($visits < 0 || $visits > OfferAccess::MAX_VISITS) {
            throw InvalidOffer::because('access_visits', 'visits', ['max' => OfferAccess::MAX_VISITS]);
        }
        if ($guests < 0 || $guests > OfferAccess::MAX_GUESTS) {
            throw InvalidOffer::because('access_guests', 'guests', ['max' => OfferAccess::MAX_GUESTS]);
        }
        if (count($slots) > OfferAccess::MAX_SLOTS) {
            throw InvalidOffer::because('access_slots', 'slots', ['max' => OfferAccess::MAX_SLOTS]);
        }
        $clean = [];
        foreach ($slots as $slot) {
            $days = array_values(array_unique(array_filter($slot['days'], fn (int $d): bool => $d >= 1 && $d <= 7)));
            sort($days);
            if ($days === []) {
                throw InvalidOffer::because('access_days', 'slots');
            }
            if (! self::time($slot['from']) || ! self::time($slot['to'])
                || OfferAccess::minutes($slot['from']) >= OfferAccess::minutes($slot['to'])) {
                throw InvalidOffer::because('access_hours', 'slots');
            }
            $clean[] = ['days' => $days, 'from' => $slot['from'], 'to' => $slot['to']];
        }
        $visits = $offer->all_branches_access ? 0 : $visits;
        if (($offer->access_slots ?? []) === $clean && $offer->visits_elsewhere === $visits && $offer->guests_per_month === $guests) {
            return $offer;
        }

        return DB::transaction(function () use ($offer, $clean, $visits, $guests, $by): Offer {
            $offer->fill(['access_slots' => $clean === [] ? null : $clean, 'visits_elsewhere' => $visits, 'guests_per_month' => $guests])->save();
            $this->history->handle($offer->id, OfferEventKind::AccessChanged, ['slots' => $clean, 'visits' => $visits, 'guests' => $guests], $by);

            return $offer;
        });
    }

    /** « 06:00 » à « 24:00 », par quart d'heure ou minute près. */
    private static function time(string $value): bool
    {
        if (preg_match('/^([01]\d|2[0-4]):([0-5]\d)$/', $value, $m) !== 1) {
            return false;
        }

        return (int) $m[1] < 24 || $m[2] === '00';
    }
}
