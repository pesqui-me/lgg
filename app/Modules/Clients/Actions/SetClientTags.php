<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Models\Tag;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pose les étiquettes d'un client. On ne peut ajouter que des étiquettes en usage ; une étiquette
 * retirée de la liste reste sur la fiche tant qu'on ne l'enlève pas.
 */
final readonly class SetClientTags
{
    /**
     * @param  list<int>  $tagIds
     * @return list<int> les étiquettes du client après l'opération
     */
    public function handle(Person $person, array $tagIds, ?int $by = null): array
    {
        return DB::transaction(function () use ($person, $tagIds, $by): array {
            $current = $person->tags()->pluck('client_tags.id')->map(fn (mixed $id): int => (int) $id)->all();
            $wanted = array_values(array_unique(array_map('intval', $tagIds)));
            $addable = Tag::query()->active()->whereIn('id', array_diff($wanted, $current))->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
            $removed = array_values(array_diff($current, $wanted));

            if ($removed !== []) {
                $person->tags()->detach($removed);
            }
            $now = CarbonImmutable::now();
            foreach ($addable as $id) {
                $person->tags()->attach($id, ['added_by' => $by, 'created_at' => $now]);
            }

            $kept = array_values(array_diff($current, $removed));
            $result = array_values(array_unique([...$kept, ...$addable]));
            sort($result);

            return $result;
        });
    }
}
