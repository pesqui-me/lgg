<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presenters;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Support\I18n\Translate;
use App\Support\Money\Money;

/**
 * Une ligne de prix telle qu'on la lit partout : « 3 mois · 54 000 F, soit 18 000 F par mois, −10 % ».
 */
final class PriceRow
{
    /**
     * @return array{label: string, code: string, price: string|null, perMonth: string|null, saving: int}
     */
    public static function present(Offer $offer, OfferDuration $duration, ?Money $price, ?Money $oneMonth, string $locale): array
    {
        return [
            'label' => self::label($offer, $duration, $locale),
            'code' => $duration->code,
            'price' => $price?->format($locale),
            ...self::per($offer, $duration, $price, $oneMonth, $locale),
        ];
    }

    public static function label(Offer $offer, OfferDuration $duration, string $locale): string
    {
        $label = OfferTerms::durationLabel($offer->kind, $duration->duration_value, $duration->duration_unit, $duration->sessions, $locale);

        return $label !== '' ? $label : Translate::text('catalog::catalog.list.single_row', [], $locale);
    }

    /**
     * L'équivalent par mois (abonnement) ou par séance (carnet), et l'économie face à un mois.
     *
     * @return array{perMonth: string|null, saving: int}
     */
    public static function per(Offer $offer, OfferDuration $duration, ?Money $price, ?Money $oneMonth, string $locale): array
    {
        $perMonth = null;
        $saving = 0;
        $months = OfferTerms::months($duration->duration_value, $duration->duration_unit);
        if ($price !== null && $offer->kind === OfferKind::Membership && $months !== null && $months > 1) {
            $monthly = OfferTerms::perMonth($price, $months);
            $perMonth = Translate::text('catalog::catalog.list.per_month', ['amount' => $monthly->format($locale)], $locale);
            $saving = $oneMonth !== null ? OfferTerms::saving($monthly, $oneMonth) : 0;
        }
        if ($price !== null && $offer->kind === OfferKind::Pass && $duration->sessions !== null && $duration->sessions > 1) {
            $each = Money::of(intdiv(2 * $price->amountMinor + $duration->sessions, 2 * $duration->sessions), $price->currency);
            $perMonth = Translate::text('catalog::catalog.list.per_session', ['amount' => $each->format($locale)], $locale);
        }

        return ['perMonth' => $perMonth, 'saving' => $saving];
    }
}
