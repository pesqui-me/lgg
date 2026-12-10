<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Events\ClientsMerged;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Person;
use Illuminate\Support\Facades\DB;

/**
 * Fusionne un doublon dans la fiche gardée : les informations manquantes sont reprises,
 * le doublon est archivé et pointe vers la fiche gardée. Les autres modules rattachent
 * leurs données en écoutant ClientsMerged.
 */
final readonly class MergeClients
{
    private const array FILLABLE = ['phone', 'phone_key', 'email', 'birth_date', 'gender', 'home_branch_id'];

    public function handle(Person $kept, Person $removed, ?int $by = null): Person
    {
        if ($kept->is($removed)) {
            throw ClientRefused::because('merge_same');
        }
        if ($kept->trashed() || $removed->trashed() || $kept->merged_into_id !== null || $removed->merged_into_id !== null) {
            throw ClientRefused::because('merge_archived');
        }

        return DB::transaction(function () use ($kept, $removed, $by): Person {
            foreach (self::FILLABLE as $column) {
                if ($kept->getAttribute($column) === null && $removed->getAttribute($column) !== null) {
                    $kept->setAttribute($column, $removed->getAttribute($column));
                }
            }
            $notes = array_filter([$kept->notes, $removed->notes]);
            $kept->notes = $notes === [] ? null : implode("\n\n", array_unique($notes));
            $kept->save();

            $removed->merged_into_id = $kept->id;
            $removed->save();
            $removed->delete();

            event(new ClientsMerged($kept->id, $removed->id, $by));

            return $kept;
        });
    }
}
