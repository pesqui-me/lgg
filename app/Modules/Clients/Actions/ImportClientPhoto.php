<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Person;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pose une photo d'un lot (reprise d'un ancien logiciel, dossier de photos) sur la bonne fiche :
 * le nom du fichier est le code du client, nouveau ou ancien (« 2004513687214.jpg »).
 * Une fiche qui a déjà sa photo la garde, sauf si on demande de remplacer.
 */
final readonly class ImportClientPhoto
{
    public function __construct(private ChangeClientPhoto $change) {}

    public function handle(string $fileName, string $contents, bool $replace = false): Person
    {
        $code = self::code($fileName);
        if ($code === '') {
            throw ClientRefused::because('photo_no_match');
        }

        $person = Person::query()->whereNull('merged_into_id')
            ->where(fn (Builder $q) => $q->where('code', $code)->orWhere('legacy_code', $code))
            ->first();
        if ($person === null) {
            throw ClientRefused::because('photo_no_match');
        }
        if ($person->photo_path !== null && ! $replace) {
            throw ClientRefused::because('photo_exists');
        }

        return $this->change->handle($person, $contents);
    }

    /** « 2004513687214 (1).JPG » → « 2004513687214 » ; « lg000032.png » → « LG000032 ». */
    public static function code(string $fileName): string
    {
        $stem = pathinfo(basename(str_replace('\\', '/', $fileName)), PATHINFO_FILENAME);
        $stem = (string) preg_replace('/\s*\(\d+\)$/', '', $stem);

        return mb_strtoupper((string) preg_replace('/\s+/u', '', $stem));
    }
}
