<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Models\Tag;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pose ou retire une étiquette sur plusieurs fiches d'un coup (sélection de la liste). On ne pose
 * qu'une étiquette en usage ; on peut toujours en retirer une.
 */
final readonly class TagClients
{
    /** Au-delà, la sélection est sans doute une erreur : on refuse plutôt que d'étiqueter le fichier. */
    public const int MAX = 500;

    /**
     * @param  list<int>  $personIds
     * @return int le nombre de fiches changées
     */
    public function handle(array $personIds, Tag $tag, bool $add = true, ?int $by = null): int
    {
        if ($add && $tag->archived_at !== null) {
            throw ClientRefused::because('tag_archived');
        }
        $personIds = array_values(array_unique($personIds));
        if (count($personIds) > self::MAX) {
            throw ClientRefused::because('too_many_selected');
        }

        return DB::transaction(function () use ($personIds, $tag, $add, $by): int {
            $people = Person::query()->whereIn('id', $personIds)->whereNull('merged_into_id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
            $tagged = DB::table('client_person_tag')->where('tag_id', $tag->id)->whereIn('person_id', $people)->pluck('person_id')->map(fn (mixed $id): int => (int) $id)->all();

            if (! $add) {
                return DB::table('client_person_tag')->where('tag_id', $tag->id)->whereIn('person_id', $tagged)->delete();
            }

            $now = CarbonImmutable::now();
            $rows = array_map(
                fn (int $id): array => ['person_id' => $id, 'tag_id' => $tag->id, 'added_by' => $by, 'created_at' => $now],
                array_values(array_diff($people, $tagged)),
            );
            DB::table('client_person_tag')->insert($rows);

            return count($rows);
        });
    }
}
