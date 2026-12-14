<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Events\ClientErased;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\CardDelivery;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\ClientImportRow;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use App\Support\Clients\ClientErasure;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Efface les données personnelles d'un client qui le demande : nom, coordonnées, naissance, photo,
 * pièces jointes, notes de l'équipe, carte, convention et étiquettes ; les autres modules effacent
 * les leurs (événement ClientErased). Restent la fiche archivée sous son code, ses ventes et ses
 * abonnements passés pour la comptabilité, et ses accords datés comme preuve. Irréversible.
 *
 * Refusé tant qu'un module s'y oppose (abonnement en cours, reste à payer) : on règle d'abord.
 * Archiver une fiche, au contraire, n'efface rien.
 */
final readonly class EraseClient
{
    /** Colonnes de la fiche remises à vide (le nom devient « Client effacé » à l'affichage). */
    private const array WIPED = [
        'phone', 'phone_key', 'email', 'birth_date', 'gender', 'photo_path', 'photo_at',
        'emergency_name', 'emergency_phone', 'source', 'notes', 'convention_id', 'convention_ref',
        'legacy_code', 'card_token',
    ];

    public function __construct(private ClientErasure $erasure) {}

    public function handle(Person $person, ?int $by = null): Person
    {
        if ($person->merged_into_id !== null) {
            throw ClientRefused::because('merged');
        }
        if ($person->isErased()) {
            throw ClientRefused::because('already_erased');
        }
        if ($this->erasure->blockers($person->id) !== []) {
            throw ClientRefused::because('erase_blocked');
        }

        $photo = $person->photo_path;
        $documents = ClientDocument::withTrashed()->where('person_id', $person->id)->pluck('path')->filter()->values()->all();

        DB::transaction(function () use ($person, $by): void {
            ClientNote::withTrashed()->where('person_id', $person->id)->forceDelete();
            ClientDocument::withTrashed()->where('person_id', $person->id)->forceDelete();
            CardDelivery::query()->where('person_id', $person->id)->delete();
            DB::table('client_person_tag')->where('person_id', $person->id)->delete();
            // Les lignes d'un import récent gardent les cellules du fichier : on les vide.
            ClientImportRow::query()->where('person_id', $person->id)->update(['cells' => '[]', 'detail' => null, 'warnings' => null]);

            $person->forceFill(array_fill_keys(self::WIPED, null) + [
                'first_name' => '',
                'last_name' => '',
                'erased_at' => CarbonImmutable::now(),
                'erased_by' => $by,
            ])->save();
            if (! $person->trashed()) {
                $person->delete();
            }

            // Émis une fois la fiche effacée pour de bon (après commit), comme tout événement de domaine.
            event(new ClientErased($person->id, $by));
        });

        // Les fichiers en dernier : un disque ne se « rembobine » pas.
        $disk = Storage::disk(ChangeClientPhoto::DISK);
        if ($photo !== null) {
            $disk->delete($photo);
        }
        $files = Storage::disk(AddClientDocument::DISK);
        foreach ($documents as $path) {
            $files->delete((string) $path);
        }
        $files->deleteDirectory('clients/documents/'.$person->public_id);

        return $person;
    }
}
