<?php

declare(strict_types=1);

namespace App\Modules\Site\Queries;

use App\Modules\Site\Data\SiteImageView;
use App\Modules\Site\Enums\ImageSlot;
use App\Modules\Site\Models\SiteImage;
use Illuminate\Support\Facades\Storage;

/**
 * Images du site, chargées une fois par requête.
 */
final class SiteImages
{
    /** @var array<string, SiteImageView>|null */
    private ?array $loaded = null;

    public function get(ImageSlot $slot, ?int $branchId = null): ?SiteImageView
    {
        return $this->byKey($slot->key($branchId));
    }

    public function byKey(string $key): ?SiteImageView
    {
        $this->loaded ??= SiteImage::query()->get()->mapWithKeys(fn (SiteImage $image): array => [
            $image->key => new SiteImageView(
                collect($image->variants)->mapWithKeys(fn (string $path, int|string $w): array => [(int) $w => Storage::disk('public')->url($path)])->sortKeysDesc()->all(),
                $image->width,
                $image->height,
            ),
        ])->all();

        return $this->loaded[$key] ?? null;
    }

    public function forOfferKind(string $kind): ?SiteImageView
    {
        $slot = ImageSlot::forOfferKind($kind);

        return $slot === null ? null : $this->get($slot);
    }
}
