<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Support;

use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Support\Spreadsheet\CellText;

/**
 * Devine la formule NOGYM qui correspond à une formule de l'ancien logiciel : même nom ou même
 * code, sinon un nom qui contient tous ses mots, au besoin abrégés (« MENSUEL MUSCU ») ; entre
 * plusieurs, la durée qui ressemble à celle des lignes du fichier (« Mensuel » : des abonnements
 * d'environ 30 jours). Dans le doute, rien : la direction choisit à l'écran.
 */
final class ImportOffers
{
    /**
     * @param  list<OfferSummary>  $offers
     * @param  int|null  $days  durée habituelle des lignes de cette formule dans le fichier
     */
    public static function guess(string $label, array $offers, ?int $days): ?string
    {
        $key = CellText::simplify($label);
        if ($key === '') {
            return null;
        }

        $same = array_values(array_filter($offers, fn (OfferSummary $o): bool => in_array($key, [CellText::simplify($o->name), CellText::simplify($o->code)], true)));
        if (count($same) === 1) {
            return $same[0]->publicId;
        }

        $words = explode(' ', $key);
        $named = array_values(array_filter($offers, function (OfferSummary $o) use ($key, $words): bool {
            $name = explode(' ', CellText::simplify($o->name));

            return CellText::simplify($o->offerName) === $key || array_filter($words, fn (string $w): bool => ! self::fits($w, $name)) === [];
        }));
        if (count($named) === 1) {
            return $named[0]->publicId;
        }
        if ($named === [] || $days === null) {
            return null;
        }

        // Plusieurs formules du même nom (« Mensuel · 1 mois », « Mensuel · 3 mois ») : la durée
        // tranche, si une seule colle. Une durée seule ne suffit jamais (« VIP » n'est pas « Mensuel »).
        $close = array_values(array_filter($named, function (OfferSummary $o) use ($days): bool {
            $length = self::days($o);

            return $length !== null && abs($length - $days) <= max(3, intdiv($length, 10));
        }));

        return count($close) === 1 ? $close[0]->publicId : null;
    }

    /**
     * Un mot du fichier se retrouve dans le nom : tel quel, ou abrégé (« muscu » pour
     * « musculation », « mens » pour « mensuel ») ; un nombre, seulement tel quel.
     *
     * @param  list<string>  $name
     */
    private static function fits(string $word, array $name): bool
    {
        foreach ($name as $part) {
            if ($part === $word || (mb_strlen($word) >= 3 && ! ctype_digit($word) && str_starts_with($part, $word))) {
                return true;
            }
        }

        return false;
    }

    /** Durée approximative en jours (un mois = 30 jours). */
    public static function days(OfferSummary $offer): ?int
    {
        if ($offer->durationValue === null || $offer->durationUnit === null) {
            return null;
        }

        return $offer->durationValue * match ($offer->durationUnit) {
            DurationUnit::Day => 1,
            DurationUnit::Week => 7,
            DurationUnit::Month => 30,
            DurationUnit::Year => 365,
        };
    }
}
