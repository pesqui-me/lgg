<?php

declare(strict_types=1);

namespace App\Modules\Shell\Queries;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Organization\Contracts\Settings;
use GdImage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Les icônes de l'application installée, tirées de l'identité réglée dans l'application : le logo
 * de l'entreprise centré sur fond blanc, ou, sans logo, le « trait » de la marque sur sa couleur.
 * La variante « maskable » garde le dessin dans la zone sûre des icônes rondes d'Android.
 */
final readonly class AppIcons
{
    /** Tailles servies : 180 (iPhone, iPad), 192 et 512 (Android, ordinateur). */
    public const array SIZES = [180, 192, 512];

    public function __construct(
        private Settings $settings,
        private Branding $branding,
    ) {}

    /** Empreinte de l'identité : change quand le logo ou la couleur change. */
    public function version(): string
    {
        return substr(md5($this->logoPath().'|'.$this->branding->current()->color), 0, 12);
    }

    public function png(int $size, bool $maskable = false): string
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new RuntimeException("Taille d'icône non servie : {$size}");
        }

        return Cache::remember(
            'shell.app-icon.'.$this->version().'.'.$size.($maskable ? '.maskable' : ''),
            now()->addDays(30),
            fn (): string => $this->paint($size, $maskable),
        );
    }

    /** @param int<1, max> $size */
    private function paint(int $size, bool $maskable): string
    {
        $canvas = imagecreatetruecolor($size, $size);
        if ($canvas === false) {
            throw new RuntimeException('GD indisponible');
        }

        $logo = $this->logo();
        if ($logo !== null) {
            self::fill($canvas, '#ffffff');
            // Marge : 12 % autour du logo, 22 % pour rester dans le cercle d'une icône « maskable ».
            $box = (int) round($size * ($maskable ? 0.56 : 0.76));
            $width = imagesx($logo);
            $height = imagesy($logo);
            $scale = min($box / $width, $box / $height);
            $w = max(1, (int) round($width * $scale));
            $h = max(1, (int) round($height * $scale));
            imagealphablending($canvas, true);
            imagecopyresampled($canvas, $logo, intdiv($size - $w, 2), intdiv($size - $h, 2), 0, 0, $w, $h, $width, $height);
        } else {
            $color = $this->branding->current()->color;
            self::fill($canvas, $color);
            $this->trait($canvas, $size, $maskable, $this->branding->current()->palette['--ng-on-brand'] ?? '#ffffff');
        }

        ob_start();
        imagepng($canvas, null, 9);

        return (string) ob_get_clean();
    }

    /** Le « trait » de la marque : une barre inclinée à −12°, au centre. */
    private function trait(GdImage $canvas, int $size, bool $maskable, string $hex): void
    {
        $height = $size * ($maskable ? 0.42 : 0.56);
        $width = $size * ($maskable ? 0.13 : 0.17);
        $shift = $height * tan(deg2rad(12)) / 2;
        $cx = $size / 2;
        $cy = $size / 2;
        $top = $cy - $height / 2;
        $bottom = $cy + $height / 2;
        $points = [
            (int) round($cx - $width / 2 + $shift), (int) round($top),
            (int) round($cx + $width / 2 + $shift), (int) round($top),
            (int) round($cx + $width / 2 - $shift), (int) round($bottom),
            (int) round($cx - $width / 2 - $shift), (int) round($bottom),
        ];
        imageantialias($canvas, true);
        imagefilledpolygon($canvas, $points, self::color($canvas, $hex));
    }

    private function logo(): ?GdImage
    {
        $path = $this->logoPath();
        if ($path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }
        $bytes = Storage::disk('public')->get($path);
        $image = $bytes === null ? false : @imagecreatefromstring($bytes);

        return $image === false ? null : $image;
    }

    private function logoPath(): string
    {
        return (string) $this->settings->get('organization.logo_path');
    }

    private static function fill(GdImage $canvas, string $hex): void
    {
        imagefill($canvas, 0, 0, self::color($canvas, $hex));
    }

    private static function color(GdImage $canvas, string $hex): int
    {
        $hex = ltrim($hex, '#');
        if (preg_match('/^[0-9a-f]{6}$/i', $hex) !== 1) {
            $hex = '1d1d1b';
        }
        $channel = fn (int $offset): int => max(0, min(255, (int) hexdec(substr($hex, $offset, 2))));
        $color = imagecolorallocate($canvas, $channel(0), $channel(2), $channel(4));

        return $color === false ? 0 : $color;
    }
}
