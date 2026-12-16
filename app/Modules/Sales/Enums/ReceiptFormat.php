<?php

declare(strict_types=1);

namespace App\Modules\Sales\Enums;

use App\Support\I18n\Translate;

/**
 * Le papier du reçu : ticket d'imprimante thermique (80 ou 58 mm) ou page A4 d'une imprimante de bureau.
 */
enum ReceiptFormat: string
{
    case Thermal80 = '80';
    case Thermal58 = '58';
    case A4 = 'a4';

    public static function fromSetting(string|int|bool $value): self
    {
        return self::tryFrom((string) $value) ?? self::Thermal80;
    }

    public function label(): string
    {
        return Translate::text('sales::sales.receipt_settings.format.'.$this->value);
    }

    public function hint(): string
    {
        return $this === self::A4
            ? Translate::text('sales::sales.receipt_settings.format_hint_a4')
            : Translate::text('sales::sales.receipt_settings.format_hint_thermal', ['mm' => $this->value]);
    }

    public function isThermal(): bool
    {
        return $this !== self::A4;
    }
}
