<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Queries\RegistrationFees;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;
use App\Support\Money\Money;
use InvalidArgumentException;

/**
 * Active ou coupe les frais d'inscription d'une succursale, avec leur montant. Coupés, le montant
 * est gardé pour la prochaine fois. Ils ne touchent que les ventes à venir : un reçu déjà fait
 * ne change pas.
 */
final readonly class SetRegistrationFee
{
    public function __construct(
        private UpdateSetting $update,
        private Settings $settings,
    ) {}

    /**
     * @param  string  $amount  tel que saisi (« 5 000 ») ; vide = garder le montant enregistré
     *
     * @throws InvalidOffer
     */
    public function handle(int $branchId, bool $on, string $amount = '', ?int $by = null): ?Money
    {
        $value = trim($amount);
        $minor = null;
        if ($value !== '') {
            try {
                $money = Money::fromDecimal(str_replace([' ', "\u{00A0}", "\u{202F}"], '', $value), (string) $this->settings->get('organization.currency'));
            } catch (InvalidArgumentException) {
                throw InvalidOffer::because('fee_amount', 'amount');
            }
            if ($money->isNegative() || $money->amountMinor > RegistrationFees::MAX) {
                throw InvalidOffer::because('fee_amount', 'amount');
            }
            $minor = $money->amountMinor;
        }
        $kept = $minor ?? (int) $this->settings->get(RegistrationFees::AMOUNT, $branchId);
        if ($on && $kept <= 0) {
            throw InvalidOffer::because('fee_required', 'amount');
        }

        if ($minor !== null) {
            $this->update->handle(RegistrationFees::AMOUNT, $minor, SettingScope::Branch, $branchId, $by);
        }
        $this->update->handle(RegistrationFees::ON, $on, SettingScope::Branch, $branchId, $by);

        return $on ? Money::of($kept, (string) $this->settings->get('organization.currency')) : null;
    }
}
