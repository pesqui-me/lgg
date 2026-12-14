<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Models\Tag;
use Carbon\CarbonImmutable;

/** Retire une étiquette de la liste (ou la remet). Les fiches qui la portent la gardent. */
final readonly class ArchiveTag
{
    public function handle(Tag $tag, bool $archived = true): Tag
    {
        $tag->forceFill(['archived_at' => $archived ? ($tag->archived_at ?? CarbonImmutable::now()) : null])->save();

        return $tag;
    }
}
