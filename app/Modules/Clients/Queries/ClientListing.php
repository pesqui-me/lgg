<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Models\Convention;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Models\Tag;
use App\Support\Clients\ClientSegment;
use App\Support\Clients\ClientSegments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * La liste des clients et ses filtres en un toucher : tous, les groupes du droit d'accès (actifs,
 * expirent bientôt, à relancer, en pause), sans photo, une convention, une étiquette, les fiches
 * archivées. Les pré-inscriptions, qui ne sont pas encore des fiches, ont leur propre requête.
 */
final readonly class ClientListing
{
    public const string ALL = 'all';

    public const string NO_PHOTO = 'nophoto';

    public const string ARCHIVED = 'archived';

    public const string PRE = 'pre';

    public const string CONVENTION = 'convention-';

    public const string TAG = 'tag-';

    public const string SORT_RECENT = 'recent';

    public const string SORT_NAME = 'name';

    /**
     * Les groupes du droit d'accès dans la succursale regardée (vides si le module n'est pas là).
     *
     * @return array<string, list<int>>
     */
    public function segments(?int $branchId): array
    {
        $empty = array_fill_keys(array_map(fn (ClientSegment $s): string => $s->value, ClientSegment::cases()), []);

        return app()->bound(ClientSegments::class) ? app(ClientSegments::class)->people($branchId) + $empty : $empty;
    }

    /**
     * Le nombre de fiches derrière chaque filtre fixe.
     *
     * @param  array<string, list<int>>  $segments
     * @return array<string, int>
     */
    public function counts(array $segments): array
    {
        $counts = [
            self::ALL => Person::query()->count(),
            self::NO_PHOTO => Person::query()->whereNull('photo_path')->count(),
            self::ARCHIVED => Person::onlyTrashed()->whereNull('merged_into_id')->count(),
        ];
        foreach ($segments as $key => $ids) {
            $counts[$key] = $ids === [] ? 0 : Person::query()->whereIn('id', $ids)->count();
        }

        return $counts;
    }

    /**
     * Une page de la liste. Les groupes ordonnés (expirent bientôt, à relancer) gardent leur ordre ;
     * les autres suivent le tri choisi.
     *
     * @param  array<string, list<int>>  $segments
     * @return LengthAwarePaginator<int, Person>
     */
    public function page(string $filter, string $search, string $sort, array $segments, int $page, int $perPage = 25): LengthAwarePaginator
    {
        [$query, $ids] = $this->matching($filter, $search, $sort, $segments);
        if ($ids === null) {
            return $query->with(['convention'])->paginate($perPage, page: $page);
        }

        $slice = array_slice($ids, ($page - 1) * $perPage, $perPage);
        $people = Person::query()->with(['convention'])->whereIn('id', $slice)->get()->keyBy('id');
        $items = array_values(array_filter(array_map(fn (int $id): ?Person => $people->get($id), $slice)));

        return new LengthAwarePaginator($items, count($ids), $perPage, $page, ['path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'page']);
    }

    /**
     * Toutes les fiches du filtre, dans l'ordre de la liste, par paquets (pour l'export).
     *
     * @param  array<string, list<int>>  $segments
     * @param  int<1, max>  $size
     * @return \Generator<int, Collection<int, Person>>
     */
    public function chunks(string $filter, string $search, string $sort, array $segments, int $size = 500): \Generator
    {
        [$query, $ids] = $this->matching($filter, $search, $sort, $segments);
        if ($ids === null) {
            $offset = 0;
            do {
                $chunk = (clone $query)->with(['convention', 'tags'])->offset($offset)->limit($size)->get();
                $offset += $size;
                if ($chunk->isNotEmpty()) {
                    yield $chunk;
                }
            } while ($chunk->count() === $size);

            return;
        }

        foreach (array_chunk($ids, $size) as $slice) {
            $people = Person::withTrashed()->with(['convention', 'tags'])->whereIn('id', $slice)->get()->keyBy('id');
            yield collect(array_values(array_filter(array_map(fn (int $id): ?Person => $people->get($id), $slice))));
        }
    }

    /**
     * La requête triée du filtre ; pour un groupe ordonné (expirent bientôt, à relancer), la liste
     * des identifiants dans l'ordre du groupe (le plus urgent d'abord).
     *
     * @param  array<string, list<int>>  $segments
     * @return array{0: Builder<Person>, 1: list<int>|null}
     */
    private function matching(string $filter, string $search, string $sort, array $segments): array
    {
        $query = $filter === self::ARCHIVED ? Person::onlyTrashed()->whereNull('merged_into_id') : Person::query();
        $query = ClientDirectory::filter($query, $search);

        $ordered = in_array($filter, [ClientSegment::Ending->value, ClientSegment::Lapsed->value], true);
        if (isset($segments[$filter])) {
            $query->whereIn('id', $segments[$filter]);
        } elseif ($filter === self::NO_PHOTO) {
            $query->whereNull('photo_path');
        } elseif (str_starts_with($filter, self::CONVENTION)) {
            $convention = Convention::query()->where('public_id', substr($filter, strlen(self::CONVENTION)))->first();
            $query->where('convention_id', $convention->id ?? 0);
        } elseif (str_starts_with($filter, self::TAG)) {
            $tag = Tag::query()->where('public_id', substr($filter, strlen(self::TAG)))->first();
            $query->whereHas('tags', fn (Builder $q) => $q->whereKey($tag->id ?? 0));
        }

        if (! $ordered) {
            $sort === self::SORT_NAME ? $query->orderBy('last_name')->orderBy('first_name')->orderBy('id') : $query->orderByDesc('id');

            return [$query, null];
        }

        $matching = array_flip($query->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());

        return [$query, array_values(array_filter($segments[$filter], fn (int $id): bool => isset($matching[$id])))];
    }
}
