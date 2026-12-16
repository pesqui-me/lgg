<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Organization\Actions\ResetSetting;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Enums\ReceiptFormat;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Queries\ReceiptSettings;

/**
 * Un champ du reçu (Réglages › Caisse), pour toutes les salles (branchId null) ou pour une salle.
 * Vide, le champ reprend la valeur d'au-dessus. Le message du bas se règle langue par langue.
 */
final readonly class SaveReceiptSetting
{
    public const int NAME_MAX = 60;

    public const int TAX_ID_MAX = 20;

    public const int PHONE_MAX = 30;

    public const int FOOTER_MAX = 120;

    private const array KEYS = [
        'format' => ReceiptSettings::FORMAT,
        'name' => ReceiptSettings::NAME,
        'taxId' => ReceiptSettings::TAX_ID,
        'phone' => ReceiptSettings::PHONE,
        'footer' => ReceiptSettings::FOOTER,
        'email' => ReceiptSettings::EMAIL,
    ];

    public function __construct(
        private UpdateSetting $update,
        private ResetSetting $reset,
        private Settings $settings,
    ) {}

    /** @return list<string> */
    public static function fields(): array
    {
        return array_keys(self::KEYS);
    }

    public function handle(?int $branchId, string $field, string|bool|null $value, string $locale, ?int $by = null): void
    {
        $key = self::KEYS[$field] ?? throw SaleRefused::because('receipt_field');
        $scope = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        $text = is_string($value) ? (string) preg_replace('/\s+/u', ' ', trim($value)) : null;

        $stored = match ($field) {
            'format' => $text === null || $text === '' ? null : ((ReceiptFormat::tryFrom($text) ?? throw SaleRefused::because('receipt_format'))->value),
            'email' => is_bool($value) ? $value : null,
            'name' => $this->checked($text, self::NAME_MAX, null),
            'taxId' => $this->checked($text === null ? null : mb_strtoupper($text), self::TAX_ID_MAX, '/^[\p{L}\p{N} .\/-]+$/u', 'receipt_tax_id_characters'),
            'phone' => $this->checked($text, self::PHONE_MAX, '/^[+0-9 ().\/-]+$/', 'receipt_phone_characters'),
            default => $this->footer($scope, $branchId, $this->checked($text, self::FOOTER_MAX, null), $locale),
        };

        if ($stored === null) {
            $this->reset->handle($key, $scope, $branchId, $by);

            return;
        }
        $this->update->handle($key, $stored, $scope, $branchId, $by);
    }

    /** Toutes les valeurs de la salle redeviennent celles de toutes les salles. */
    public function forget(int $branchId, ?int $by = null): void
    {
        foreach (self::KEYS as $key) {
            $this->reset->handle($key, SettingScope::Branch, $branchId, $by);
        }
    }

    private function checked(?string $text, int $max, ?string $pattern, string $refusal = ''): ?string
    {
        if ($text === null || $text === '') {
            return null;
        }
        if (mb_strlen($text) > $max) {
            throw SaleRefused::because('receipt_too_long', ['max' => $max]);
        }
        if ($pattern !== null && preg_match($pattern, $text) !== 1) {
            throw SaleRefused::because($refusal);
        }

        return $text;
    }

    /** Le message du bas dans cette langue ; les autres langues gardent le leur. */
    private function footer(SettingScope $scope, ?int $branchId, ?string $text, string $locale): ?string
    {
        $resolved = $this->settings->resolve(ReceiptSettings::FOOTER, $branchId);
        $texts = $resolved->source === $scope ? json_decode((string) $resolved->value, true) : [];
        $texts = is_array($texts) ? array_filter($texts, fn (mixed $t, mixed $l): bool => is_string($l) && is_string($t) && $t !== '', ARRAY_FILTER_USE_BOTH) : [];
        if ($text === null) {
            unset($texts[$locale]);
        } else {
            $texts[$locale] = $text;
        }
        ksort($texts);

        return $texts === [] ? null : (string) json_encode($texts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
