<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Data\ReceiptLayout;
use App\Modules\Sales\Enums\ReceiptFormat;
use App\Support\I18n\TranslatableText;
use App\Support\I18n\Translate;

/**
 * Les réglages du reçu (Réglages › Caisse) : pour toutes les salles, et ce qu'une salle change.
 * Un champ laissé vide reprend la valeur de toutes les salles, puis celle de l'organisation.
 */
final readonly class ReceiptSettings
{
    public const string FORMAT = 'sales.receipt_format';

    public const string NAME = 'sales.receipt_name';

    public const string TAX_ID = 'sales.receipt_tax_id';

    public const string PHONE = 'sales.receipt_phone';

    public const string FOOTER = 'sales.receipt_footer';

    public const string EMAIL = 'sales.receipt_email';

    public const string DEFAULT_FORMAT = '80';

    public const bool DEFAULT_EMAIL = true;

    /** @var list<string> */
    public const array TEXTS = [self::NAME, self::TAX_ID, self::PHONE, self::FOOTER];

    public function __construct(
        private Settings $settings,
        private Branding $branding,
        private BranchCodes $codes,
    ) {}

    /** Le reçu tel qu'il s'imprime dans une salle. */
    public function for(int $branchId, string $locale): ReceiptLayout
    {
        $brand = $this->branding->current();
        $branch = $this->codes->card($branchId);
        $name = (string) $this->settings->get(self::NAME, $branchId);
        $phone = (string) $this->settings->get(self::PHONE, $branchId);

        return new ReceiptLayout(
            format: ReceiptFormat::fromSetting($this->settings->get(self::FORMAT, $branchId)),
            name: $name !== '' ? $name : $brand->name,
            place: $branch === null ? '' : implode(', ', array_filter([$branch->name, $branch->address, $branch->city], fn (?string $p): bool => $p !== null && trim($p) !== '')),
            phone: $phone !== '' ? $phone : (string) ($branch->phone ?? ''),
            taxId: (string) $this->settings->get(self::TAX_ID, $branchId),
            footer: self::footerIn((string) $this->settings->get(self::FOOTER, $branchId), $locale)
                ?? Translate::text('sales::sales.receipt.thanks', [], $locale),
            emailAuto: (bool) $this->settings->get(self::EMAIL, $branchId),
            logoUrl: $brand->logoUrl,
        );
    }

    public function emailAuto(int $branchId): bool
    {
        return (bool) $this->settings->get(self::EMAIL, $branchId);
    }

    /**
     * Ce qui est réglé à ce niveau (toutes les salles : null), sans ce qui vient d'au-dessus :
     * les champs vides montrent en grisé la valeur reprise.
     *
     * @return array{format: string|null, name: string, taxId: string, phone: string, footer: string, email: bool|null}
     */
    public function own(?int $branchId, string $locale): array
    {
        $at = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        $mine = fn (string $key): string|int|bool|null => ($r = $this->settings->resolve($key, $branchId))->source === $at ? $r->value : null;
        $format = $mine(self::FORMAT);
        $email = $mine(self::EMAIL);

        return [
            'format' => $format !== null ? ReceiptFormat::fromSetting($format)->value : null,
            'name' => (string) ($mine(self::NAME) ?? ''),
            'taxId' => (string) ($mine(self::TAX_ID) ?? ''),
            'phone' => (string) ($mine(self::PHONE) ?? ''),
            'footer' => self::footerIn((string) ($mine(self::FOOTER) ?? ''), $locale, exact: true) ?? '',
            'email' => $email !== null ? (bool) $email : null,
        ];
    }

    /**
     * Ce qu'on reprend si on ne change rien, pour le montrer en grisé : pour une salle, les valeurs
     * de toutes les salles ; pour toutes les salles, celles de NOGYM.
     *
     * @return array{format: string, name: string, taxId: string, phone: string, footer: string, email: bool}
     */
    public function inherited(?int $branchId, string $locale): array
    {
        $brand = $this->branding->current();
        $thanks = Translate::text('sales::sales.receipt.thanks', [], $locale);
        if ($branchId === null) {
            return ['format' => self::DEFAULT_FORMAT, 'name' => $brand->name, 'taxId' => '', 'phone' => '', 'footer' => $thanks, 'email' => self::DEFAULT_EMAIL];
        }
        $name = (string) $this->settings->get(self::NAME);
        $phone = (string) $this->settings->get(self::PHONE);

        return [
            'format' => ReceiptFormat::fromSetting($this->settings->get(self::FORMAT))->value,
            'name' => $name !== '' ? $name : $brand->name,
            'taxId' => (string) $this->settings->get(self::TAX_ID),
            'phone' => $phone !== '' ? $phone : (string) ($this->codes->card($branchId)->phone ?? ''),
            'footer' => self::footerIn((string) $this->settings->get(self::FOOTER), $locale) ?? $thanks,
            'email' => (bool) $this->settings->get(self::EMAIL),
        ];
    }

    /**
     * Le message du bas est un texte traduisible (une langue par clé, en JSON). Sans texte dans
     * cette langue, on prend celui de la langue principale, puis d'une autre langue, comme tout
     * texte traduisible ; sauf pour l'écran de saisie (exact), qui montre la case vide.
     */
    public static function footerIn(string $stored, string $locale, bool $exact = false): ?string
    {
        if ($stored === '') {
            return null;
        }
        $texts = json_decode($stored, true);
        if (! is_array($texts)) {
            return $exact ? null : $stored;
        }
        $text = TranslatableText::of($texts);
        if ($exact) {
            return $text->values[$locale] ?? null;
        }

        return $text->isEmpty() ? null : $text->in($locale);
    }
}
