<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presenters;

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Conditions d'une offre en mots : « Accès illimité pendant 3 mois », « 10 séances, valables
 * 2 mois », « Illimité · 3 mois », et l'équivalent par mois d'une longue durée.
 */
final class OfferTerms
{
    public static function describe(OfferKind $kind, ?int $durationValue, ?DurationUnit $unit, ?int $sessions, ?string $locale = null): string
    {
        return Translate::text('catalog::catalog.terms.'.$kind->value, [
            'duration' => self::span($durationValue, $unit, $locale),
            'sessions' => $sessions ?? 0,
        ], $locale);
    }

    public static function kind(OfferKind $kind, ?string $locale = null): string
    {
        return Translate::text('catalog::catalog.kinds.'.$kind->value, [], $locale);
    }

    /** « 3 mois », « 10 séances », « 1 semaine » ; rien pour une séance. */
    public static function durationLabel(OfferKind $kind, ?int $value, ?DurationUnit $unit, ?int $sessions, ?string $locale = null): string
    {
        return match ($kind) {
            OfferKind::Pass => trans_choice('catalog::catalog.sessions', (int) $sessions, ['count' => (int) $sessions], $locale),
            OfferKind::Single => '',
            OfferKind::Membership, OfferKind::Trial => self::span($value, $unit, $locale),
        };
    }

    /** « Illimité · 3 mois » ; une séance ou une découverte garde son nom seul. */
    public static function fullName(string $name, OfferKind $kind, string $durationLabel): string
    {
        return $kind->hasSeveralDurations() && $durationLabel !== '' ? $name.' · '.$durationLabel : $name;
    }

    /** Nombre de mois couverts (3 mois → 3, 1 an → 12) ; null pour des jours ou semaines. */
    public static function months(?int $value, ?DurationUnit $unit): ?int
    {
        return match ($unit) {
            DurationUnit::Month => $value,
            DurationUnit::Year => $value === null ? null : $value * 12,
            default => null,
        };
    }

    /** Prix ramené au mois, arrondi à l'unité mineure. */
    public static function perMonth(Money $price, int $months): Money
    {
        $months = max(1, $months);

        return Money::of(intdiv(2 * $price->amountMinor + $months, 2 * $months), $price->currency);
    }

    /** Économie en % d'un prix mensuel par rapport au prix d'un mois (0 si aucune). */
    public static function saving(Money $perMonth, Money $oneMonth): int
    {
        if ($oneMonth->amountMinor <= 0 || $perMonth->amountMinor >= $oneMonth->amountMinor) {
            return 0;
        }

        return intdiv(200 * ($oneMonth->amountMinor - $perMonth->amountMinor) + $oneMonth->amountMinor, 2 * $oneMonth->amountMinor);
    }

    private static function span(?int $value, ?DurationUnit $unit, ?string $locale): string
    {
        return $value !== null && $unit !== null
            ? trans_choice('catalog::catalog.units.'.$unit->value, $value, ['count' => $value], $locale)
            : '';
    }

    /** Un jour court pour annoncer un prix : « 1 janv. ». */
    public static function day(string $date, ?string $locale = null): string
    {
        return CarbonImmutable::parse($date)->settings(['locale' => $locale ?? app()->getLocale()])->isoFormat('D MMM');
    }

    /** Un jour complet : « 1 janvier 2027 ». */
    public static function longDay(string $date, ?string $locale = null): string
    {
        return CarbonImmutable::parse($date)->settings(['locale' => $locale ?? app()->getLocale()])->isoFormat('D MMMM YYYY');
    }
}
