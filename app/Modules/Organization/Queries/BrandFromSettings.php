<?php

declare(strict_types=1);

namespace App\Modules\Organization\Queries;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\Brand;
use Illuminate\Support\Facades\Storage;

/**
 * Lit l'identité de l'entreprise dans les réglages et dérive la palette de la couleur choisie.
 */
final class BrandFromSettings implements Branding
{
    private ?Brand $brand = null;

    public function __construct(private readonly Settings $settings) {}

    public function current(): Brand
    {
        if ($this->brand !== null) {
            return $this->brand;
        }

        $logo = (string) $this->settings->get('organization.logo_path');
        $color = (string) $this->settings->get('organization.brand_color');
        $logoDark = (string) $this->settings->get('organization.logo_dark_path');

        return $this->brand = new Brand(
            (string) $this->settings->get('organization.name'),
            $logo === '' ? null : Storage::disk('public')->url($logo),
            $color,
            self::palette($color),
            (string) $this->settings->get('organization.contact_email'),
            (string) $this->settings->get('organization.contact_phone'),
            self::nightPalette($color),
            $logoDark === '' ? null : Storage::disk('public')->url($logoDark),
        );
    }

    /**
     * @return array<string, string>
     */
    public static function palette(string $hex): array
    {
        [$r, $g, $b] = self::rgb($hex);

        // Luminance relative (WCAG) : noir ou blanc, celui qui contraste le plus (seuil 0,179).
        $lin = fn (int $c): float => ($v = $c / 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        $luminance = 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);

        return [
            '--ng-brand' => $hex,
            '--ng-brand-strong' => self::mix([$r, $g, $b], [0, 0, 0], 0.12),
            '--ng-on-brand' => $luminance > 0.179 ? '#1d1d1b' : '#ffffff',
            '--ng-brand-ink' => self::mix([$r, $g, $b], [0, 0, 0], 0.4),
            '--ng-brand-soft' => self::mix([$r, $g, $b], [255, 255, 255], 0.84),
        ];
    }

    /**
     * Palette du thème nuit (site public) : la couleur est éclaircie si elle manque de
     * contraste sur fond sombre.
     *
     * @return array<string, string>
     */
    public static function nightPalette(string $hex): array
    {
        $rgb = self::rgb($hex);
        $base = self::luminance($rgb) < 0.18 ? self::rgb(self::mix($rgb, [255, 255, 255], 0.35)) : $rgb;

        return [
            '--ng-brand' => self::mix($base, $base, 0.0),
            '--ng-brand-strong' => self::mix($base, [255, 255, 255], 0.2),
            '--ng-on-brand' => self::luminance($base) > 0.179 ? '#1d1d1b' : '#ffffff',
            '--ng-brand-ink' => self::mix($base, [255, 255, 255], 0.3),
            '--ng-brand-soft' => self::mix($base, [14, 14, 13], 0.78),
        ];
    }

    /**
     * Luminance relative (WCAG).
     *
     * @param  array{int, int, int}  $rgb
     */
    private static function luminance(array $rgb): float
    {
        $lin = fn (int $c): float => ($v = $c / 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;

        return 0.2126 * $lin($rgb[0]) + 0.7152 * $lin($rgb[1]) + 0.0722 * $lin($rgb[2]);
    }

    /**
     * @return array{int, int, int}
     */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /**
     * @param  array{int, int, int}  $from
     * @param  array{int, int, int}  $to
     */
    private static function mix(array $from, array $to, float $amount): string
    {
        $out = '#';
        foreach ([0, 1, 2] as $i) {
            $out .= str_pad(dechex((int) round($from[$i] + ($to[$i] - $from[$i]) * $amount)), 2, '0', STR_PAD_LEFT);
        }

        return $out;
    }
}
