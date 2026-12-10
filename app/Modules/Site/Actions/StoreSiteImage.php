<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Site\Enums\ImageSlot;
use App\Modules\Site\Exceptions\ImageRefused;
use App\Modules\Site\Models\SiteImage;
use App\Modules\Site\Support\WebpRenderer;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Place une image dans un emplacement du site : recadrage au centre aux proportions de
 * l'emplacement, plusieurs largeurs en WebP, l'ancienne image est supprimée.
 * L'image de partage reçoit le logo de l'entreprise dans son tiers gauche.
 */
final readonly class StoreSiteImage
{
    /** Largeur minimale de la zone recadrée, en pixels. */
    public const int MIN_WIDTH = 600;

    public function __construct(
        private Branches $branches,
        private Settings $settings,
    ) {}

    public function handle(ImageSlot $slot, UploadedFile $file, ?int $branchId = null, ?int $by = null): SiteImage
    {
        if ($slot->perBranch() && ($branchId === null || ! $this->branches->exists($branchId))) {
            throw ImageRefused::because('unknown_club');
        }

        $source = WebpRenderer::open((string) file_get_contents((string) $file->getRealPath()));
        $crop = WebpRenderer::centerCrop(imagesx($source), imagesy($source), $slot->ratio());
        if ($crop[2] < self::MIN_WIDTH) {
            throw ImageRefused::because('too_small', ['min' => self::MIN_WIDTH]);
        }

        $key = $slot->key($branchId);
        $token = Str::lower(Str::random(8));
        $logo = $slot === ImageSlot::Share ? $this->logo() : null;
        $variants = [];
        $height = 0;
        foreach ($this->widths($slot, $crop[2]) as $width) {
            $h = (int) round($width * $slot->ratio()[1] / $slot->ratio()[0]);
            $height = $height ?: $h;
            $image = WebpRenderer::resize($source, $crop, $width, $h);
            if ($logo instanceof GdImage) {
                WebpRenderer::overlay($image, $logo, [(int) round($width * 0.06), (int) round($h * 0.3), (int) round($width * 0.28), (int) round($h * 0.4)]);
            }
            $path = 'site/'.str_replace(':', '-', $key).'-'.$token.'-'.$width.'.webp';
            Storage::disk('public')->put($path, WebpRenderer::encode($image), 'public');
            $variants[$width] = $path;
        }

        $old = SiteImage::query()->where('key', $key)->first();
        $image = DB::transaction(fn (): SiteImage => SiteImage::query()->updateOrCreate(['key' => $key], [
            'variants' => $variants,
            'width' => array_key_first($variants),
            'height' => $height,
            'updated_by' => $by,
        ]));

        if ($old !== null) {
            Storage::disk('public')->delete(array_values(array_diff($old->variants, $variants)));
        }

        return $image;
    }

    /**
     * Les largeurs de l'emplacement que la source permet, sans jamais agrandir.
     *
     * @return non-empty-list<int>
     */
    private function widths(ImageSlot $slot, int $available): array
    {
        $widths = array_values(array_filter($slot->widths(), fn (int $w): bool => $w <= $available));

        // La pleine largeur disponible, si elle apporte nettement plus que la plus grande retenue.
        if ($widths === [] || $available > $widths[0] * 1.15) {
            array_unshift($widths, $available);
        }

        return $widths;
    }

    private function logo(): ?GdImage
    {
        $path = (string) $this->settings->get('organization.logo_path');
        if ($path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }
        $logo = @imagecreatefromstring((string) Storage::disk('public')->get($path));

        return $logo instanceof GdImage ? $logo : null;
    }
}
