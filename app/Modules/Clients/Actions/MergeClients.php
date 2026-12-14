<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Events\ClientsMerged;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\CardDelivery;
use App\Modules\Clients\Models\ClientConsent;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use Illuminate\Support\Facades\DB;

/**
 * Fusionne un doublon dans la fiche gardée : les informations manquantes sont reprises (photo,
 * contact d'urgence, convention…), ses notes et étiquettes aussi ; le doublon est archivé et pointe
 * vers la fiche gardée. Les autres modules rattachent
 * leurs données en écoutant ClientsMerged.
 */
final readonly class MergeClients
{
    private const array FILLABLE = [
        'phone', 'phone_key', 'email', 'birth_date', 'gender', 'home_branch_id', 'photo_path', 'photo_at',
        'emergency_name', 'emergency_phone', 'referrer_id', 'source', 'convention_id', 'convention_ref',
    ];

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
            $kept->save();

            // Les notes, les documents, les cartes remises, les accords et les étiquettes du doublon
            // suivent la fiche gardée (pour un accord, la réponse la plus récente vaut). Sa carte
            // reste valable : son code et son lien mènent à la fiche gardée.
            ClientNote::withTrashed()->where('person_id', $removed->id)->update(['person_id' => $kept->id]);
            ClientDocument::withTrashed()->where('person_id', $removed->id)->update(['person_id' => $kept->id]);
            CardDelivery::query()->where('person_id', $removed->id)->update(['person_id' => $kept->id]);
            ClientConsent::query()->where('person_id', $removed->id)->update(['person_id' => $kept->id]);
            $keptTags = DB::table('client_person_tag')->where('person_id', $kept->id)->pluck('tag_id')->all();
            DB::table('client_person_tag')->where('person_id', $removed->id)->whereIn('tag_id', $keptTags)->delete();
            DB::table('client_person_tag')->where('person_id', $removed->id)->update(['person_id' => $kept->id]);

            $removed->merged_into_id = $kept->id;
            $removed->save();
            $removed->delete();

            event(new ClientsMerged($kept->id, $removed->id, $by));

            return $kept;
        });
    }
}
