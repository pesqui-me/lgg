<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Enums\DocumentKind;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Support\DocumentFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Range une pièce jointe sur la fiche d'un client : photographiée ou importée, avec sa date
 * d'expiration. Elle peut en remplacer une autre (la nouvelle carte étudiant de la rentrée) :
 * l'ancienne est retirée et son fichier effacé.
 */
final readonly class AddClientDocument
{
    public const string DISK = 'local';

    public const int MAX_LABEL = 80;

    public function __construct(
        private RemoveClientDocument $remove,
    ) {}

    /**
     * Vérifie ce qu'on dit d'une pièce et rend la précision propre (null si vide). « Autre »
     * demande une précision ; une date d'expiration reste plausible.
     */
    public static function label(DocumentKind $kind, ?string $label, ?CarbonImmutable $expiresOn): ?string
    {
        $label = trim((string) preg_replace('/\s+/u', ' ', (string) $label));
        if (mb_strlen($label) > self::MAX_LABEL) {
            throw ClientRefused::because('document_label');
        }
        if ($kind === DocumentKind::Other && $label === '') {
            throw ClientRefused::because('document_label_required');
        }
        if ($expiresOn !== null && ($expiresOn->year < 2000 || $expiresOn->gt(CarbonImmutable::today()->addYears(30)))) {
            throw ClientRefused::because('document_expiry');
        }

        return $label === '' ? null : $label;
    }

    public function handle(
        Person $person,
        DocumentKind $kind,
        string $contents,
        ?string $label = null,
        ?CarbonImmutable $expiresOn = null,
        ?int $by = null,
        ?ClientDocument $replaces = null,
    ): ClientDocument {
        if ($person->merged_into_id !== null) {
            throw ClientRefused::because('merged');
        }
        $label = self::label($kind, $label, $expiresOn);
        if ($replaces !== null && ($replaces->person_id !== $person->id || $replaces->trashed())) {
            throw ClientRefused::because('document_gone');
        }
        $file = DocumentFile::prepare($contents);

        $path = 'clients/documents/'.$person->public_id.'/'.Str::random(40).'.'.$file['extension'];
        Storage::disk(self::DISK)->put($path, $file['bytes']);

        try {
            return DB::transaction(function () use ($person, $kind, $label, $expiresOn, $path, $file, $by, $replaces): ClientDocument {
                $document = ClientDocument::query()->create([
                    'person_id' => $person->id,
                    'kind' => $kind,
                    'label' => $label,
                    'expires_on' => $expiresOn?->toDateString(),
                    'path' => $path,
                    'mime' => $file['mime'],
                    'size' => strlen($file['bytes']),
                    'created_by' => $by,
                ]);
                if ($replaces !== null) {
                    $this->remove->handle($replaces, $by);
                }

                return $document;
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete($path);

            throw $e;
        }
    }
}
