<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presenters;

use App\Modules\Catalog\Enums\PromotionDiscount;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Support\I18n\Translate;
use App\Support\Money\Money;

/**
 * Les mots d'une promotion, les mêmes à la caisse, sur le site et dans l'historique.
 */
final class PromotionTerms
{
    /** « −20 % », « −5 000 F CFA ». */
    public static function discount(PromotionDiscount $kind, ?int $percent, ?Money $amount, ?string $locale = null): string
    {
        return $kind === PromotionDiscount::Percent
            ? Translate::text('catalog::catalog.promotions.minus_percent', ['value' => (int) $percent], $locale)
            : Translate::text('catalog::catalog.promotions.minus_amount', ['value' => $amount?->format($locale ?? app()->getLocale()) ?? ''], $locale);
    }

    public static function discountOf(OfferPromotion $promotion, ?string $locale = null): string
    {
        return self::discount($promotion->discount_kind, $promotion->percent, $promotion->amount(), $locale);
    }

    /** « Promo de Noël −20 % » : ce que la caisse, le site et le reçu affichent. */
    public static function label(OfferPromotion $promotion, ?string $locale = null): string
    {
        return Translate::text('catalog::catalog.promotions.label', ['name' => $promotion->name->in($locale), 'discount' => self::discountOf($promotion, $locale)], $locale);
    }

    /** « du 15 déc. au 31 déc. », « le 24 déc. ». */
    public static function period(string $from, string $to, ?string $locale = null): string
    {
        return $from === $to
            ? Translate::text('catalog::catalog.promotions.on_day', ['day' => OfferTerms::day($from, $locale)], $locale)
            : Translate::text('catalog::catalog.promotions.period', ['from' => OfferTerms::day($from, $locale), 'to' => OfferTerms::day($to, $locale)], $locale);
    }

    /** « jusqu'au 31 déc. ». */
    public static function until(string $to, ?string $locale = null): string
    {
        return Translate::text('catalog::catalog.promotions.until', ['day' => OfferTerms::day($to, $locale)], $locale);
    }
}
