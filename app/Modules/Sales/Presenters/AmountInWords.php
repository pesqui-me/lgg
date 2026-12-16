<?php

declare(strict_types=1);

namespace App\Modules\Sales\Presenters;

use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Lang;
use NumberFormatter;

/**
 * Le total en lettres, comme sur un reçu ou une facture d'Afrique de l'Ouest :
 * « Arrêté à la somme de seize mille deux cent trente-cinq francs CFA. »
 */
final class AmountInWords
{
    /**
     * Null pour un montant nul, ou qui a des centimes (seuls les montants entiers s'écrivent en lettres).
     *
     * @param  string  $key  la phrase : celle du reçu, ou « Arrêtée la présente facture à la somme de… »
     */
    public static function sentence(Money $amount, string $locale, string $key = 'sales::sales.receipt.words'): ?string
    {
        $minor = abs($amount->amountMinor);
        $unit = 10 ** $amount->currency->minorDigits;
        if ($minor === 0 || $minor % $unit !== 0) {
            return null;
        }
        $words = (new NumberFormatter($locale, NumberFormatter::SPELLOUT))->format(intdiv($minor, $unit));
        if ($words === false || $words === '') {
            return null;
        }
        $code = $amount->currency->code;
        $currency = 'sales::sales.receipt.currency_words.'.$code;

        return Translate::text($key, [
            'words' => $words,
            'currency' => Lang::has($currency, $locale) ? Translate::text($currency, [], $locale) : $code,
        ], $locale);
    }
}
