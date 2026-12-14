<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Models\Person;
use Illuminate\Support\Facades\Storage;

/**
 * Retire la photo d'un client (le fichier est effacé). Le scan affichera « sans photo ».
 */
final readonly class RemoveClientPhoto
{
    public function handle(Person $person): Person
    {
        if ($person->photo_path === null) {
            return $person;
        }
        Storage::disk(ChangeClientPhoto::DISK)->delete($person->photo_path);
        $person->forceFill(['photo_path' => null, 'photo_at' => null])->save();

        return $person;
    }
}
