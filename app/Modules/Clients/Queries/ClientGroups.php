<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Models\Convention;
use App\Modules\Clients\Models\Tag;
use Illuminate\Support\Collection;

/**
 * Les conventions et les étiquettes de l'organisation, dans l'ordre alphabétique de la langue
 * de l'écran, avec le nombre de fiches de chacune.
 */
final readonly class ClientGroups
{
    /**
     * @return Collection<int, Convention>
     */
    public function conventions(bool $withArchived = false): Collection
    {
        return Convention::query()
            ->when(! $withArchived, fn ($q) => $q->active())
            ->withCount(['members' => fn ($q) => $q->whereNull('merged_into_id')])
            ->get()
            ->sortBy(fn (Convention $c): string => mb_strtolower($c->name->in()))
            ->values();
    }

    /**
     * @return Collection<int, Tag>
     */
    public function tags(bool $withArchived = false): Collection
    {
        return Tag::query()
            ->when(! $withArchived, fn ($q) => $q->active())
            ->withCount(['people' => fn ($q) => $q->whereNull('merged_into_id')])
            ->get()
            ->sortBy(fn (Tag $t): string => mb_strtolower($t->name->in()))
            ->values();
    }
}
