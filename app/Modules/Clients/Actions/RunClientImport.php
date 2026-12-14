<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Data\ImportedClient;
use App\Modules\Clients\Enums\DuplicateMode;
use App\Modules\Clients\Enums\ImportOutcome;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientImport;
use App\Modules\Clients\Models\ClientImportRow;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Support\ImportLookups;
use App\Modules\Clients\Support\ImportRowReader;
use App\Modules\Clients\Support\ImportValues;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Importe les lignes vérifiées, par paquets : le navigateur rappelle cette étape jusqu'à la fin,
 * ce qui affiche l'avancement et évite les délais dépassés d'un hébergement mutualisé. Un import
 * interrompu (onglet fermé) reprend là où il s'était arrêté.
 *
 * Chaque ligne est relue et revérifiée au moment de créer la fiche : un client inscrit au comptoir
 * entre la vérification et l'import n'est pas créé deux fois.
 */
final readonly class RunClientImport
{
    public const int CHUNK = 250;

    public function __construct(
        private ImportRowReader $reader,
        private Branches $branches,
        private Settings $settings,
    ) {}

    /**
     * @return array{done: int, total: int, finished: bool}
     */
    public function handle(ClientImport $import, ?int $by = null, int $limit = self::CHUNK): array
    {
        if ($import->finished_at === null) {
            if ($import->started_at === null) {
                $import->forceFill(['started_at' => CarbonImmutable::now()])->save();
            }

            $rows = $import->rows()
                ->whereIn('outcome', [ImportOutcome::Ready->value, ImportOutcome::Duplicate->value])
                ->orderBy('id')->limit(max(1, $limit))->get();

            if ($rows->isNotEmpty()) {
                $lookups = ImportLookups::load($this->branches, $import->branch_id);
                $prefix = mb_strtoupper(trim((string) $this->settings->get('clients.code_prefix')));
                DB::transaction(function () use ($rows, $import, $lookups, $prefix, $by): void {
                    foreach ($rows as $row) {
                        $this->process($import, $row, $lookups, $prefix, $by);
                    }
                });
            }

            $pending = $import->rows()->whereIn('outcome', [ImportOutcome::Ready->value, ImportOutcome::Duplicate->value])->exists();
            if (! $pending) {
                $import->forceFill(['finished_at' => CarbonImmutable::now()])->save();
            }
        }

        $total = $import->rows()->whereNot('outcome', ImportOutcome::Error->value)->count();
        $left = $import->rows()->whereIn('outcome', [ImportOutcome::Ready->value, ImportOutcome::Duplicate->value])->count();

        return ['done' => $total - $left, 'total' => $total, 'finished' => $import->finished_at !== null];
    }

    private function process(ClientImport $import, ClientImportRow $row, ImportLookups $lookups, string $prefix, ?int $by): void
    {
        try {
            $client = $this->reader->read($import, $row->cells, $lookups);
        } catch (ClientRefused $e) {
            $row->forceFill(['outcome' => ImportOutcome::Error, 'problem' => $e->reason, 'person_id' => null])->save();

            return;
        }

        // Revérifié maintenant : la fiche a pu être créée au comptoir depuis la vérification.
        [$existing, $reason] = $this->existing($client);
        if ($existing !== null) {
            $row->problem = 'duplicate_'.$reason;
            $row->person_id = $existing->id;
            if ($import->duplicates === DuplicateMode::Complete && $this->complete($existing, $client, $by)) {
                $row->outcome = ImportOutcome::Completed;
            } else {
                $row->outcome = ImportOutcome::Skipped;
            }
            $row->save();

            return;
        }

        try {
            $person = DB::transaction(fn (): Person => $this->create($client, $prefix, $by));
        } catch (UniqueConstraintViolationException) {
            $row->forceFill(['outcome' => ImportOutcome::Error, 'problem' => 'code_taken', 'person_id' => null])->save();

            return;
        }
        $row->forceFill(['outcome' => ImportOutcome::Created, 'problem' => null, 'person_id' => $person->id])->save();
    }

    /**
     * Fiche déjà dans NOGYM pour cette ligne (une seule requête), et ce qui la désigne : mêmes
     * règles qu'à la vérification.
     *
     * @return array{0: Person|null, 1: string}
     */
    private function existing(ImportedClient $client): array
    {
        $keys = AnalyzeClientImport::keys($client);
        if ($keys === []) {
            return [null, ''];
        }
        $candidates = Person::withTrashed()->whereNull('merged_into_id')
            ->where(function (Builder $q) use ($keys, $client): void {
                if (isset($keys['code'])) {
                    $q->orWhere('legacy_code', $keys['code'])->orWhere('code', $keys['code']);
                }
                if (isset($keys['phone'])) {
                    $q->orWhere('phone_key', $keys['phone']);
                }
                if (isset($keys['email'])) {
                    $q->orWhere('email', $keys['email']);
                }
                if (isset($keys['name'])) {
                    $q->orWhere(fn (Builder $n) => $n
                        ->whereRaw('LOWER(first_name) = ?', [mb_strtolower((string) $client->data['first_name'])])
                        ->whereRaw('LOWER(last_name) = ?', [mb_strtolower((string) $client->data['last_name'])])
                        ->whereDate('birth_date', (string) $client->data['birth_date']));
                }
            })
            ->orderBy('id')->limit(25)->get();

        foreach ($keys as $kind => $key) {
            foreach ($candidates as $person) {
                // Un téléphone ou un e-mail commun ne désigne la même personne qu'avec le même nom.
                $sameName = fn (): bool => ImportValues::sameName((string) $client->data['first_name'], (string) $client->data['last_name'], $person->first_name, $person->last_name);
                $match = match ($kind) {
                    'code' => mb_strtoupper((string) $person->legacy_code) === $key || mb_strtoupper((string) $person->code) === $key,
                    'phone' => $person->phone_key === $key && $sameName(),
                    'email' => mb_strtolower((string) $person->email) === $key && $sameName(),
                    default => $person->birth_date !== null
                        && AnalyzeClientImport::nameKey($person->first_name, $person->last_name, $person->birth_date->toDateString()) === $key,
                };
                if ($match) {
                    return [$person, $kind];
                }
            }
        }

        return [null, ''];
    }

    private function create(ImportedClient $client, string $prefix, ?int $by): Person
    {
        $person = new Person;
        $person->forceFill($client->data + [
            'legacy_code' => $client->legacyCode,
            'convention_id' => $client->conventionId,
            'created_by' => $by,
        ]);
        if ($client->joinedAt !== null) {
            // « Membre depuis » reste la date d'inscription d'origine.
            $person->created_at = $client->joinedAt;
        }
        $person->save();
        $person->code = $prefix.str_pad((string) $person->id, 6, '0', STR_PAD_LEFT);
        $person->save();

        $this->extras($person, $client, $by, fresh: true);

        return $person;
    }

    /**
     * Remplit seulement les champs vides d'une fiche existante ; ne touche jamais au nom.
     * Rend vrai si quelque chose a été ajouté.
     */
    private function complete(Person $person, ImportedClient $client, ?int $by): bool
    {
        $changed = false;
        foreach (['phone', 'email', 'birth_date', 'gender', 'emergency_name', 'emergency_phone', 'home_branch_id'] as $column) {
            $value = $client->data[$column] ?? null;
            if (($person->getAttribute($column) === null || $person->getAttribute($column) === '') && $value !== null && $value !== '') {
                $person->setAttribute($column, $value);
                if ($column === 'phone') {
                    $person->phone_key = $client->data['phone_key'] ?? null;
                }
                $changed = true;
            }
        }
        if ($person->legacy_code === null && $client->legacyCode !== null
            && ! Person::withTrashed()->where('legacy_code', $client->legacyCode)->exists()) {
            $person->legacy_code = $client->legacyCode;
            $changed = true;
        }
        if ($person->convention_id === null && $client->conventionId !== null) {
            $person->convention_id = $client->conventionId;
            $changed = true;
        }
        if ($changed) {
            $person->save();
        }

        return $this->extras($person, $client, $by) || $changed;
    }

    /** Étiquettes manquantes et note du fichier. Rend vrai si quelque chose a été ajouté. */
    private function extras(Person $person, ImportedClient $client, ?int $by, bool $fresh = false): bool
    {
        $added = false;
        $current = $fresh || $client->tagIds === [] ? [] : $person->tags()->pluck('client_tags.id')->map(fn (mixed $id): int => (int) $id)->all();
        $now = CarbonImmutable::now();
        foreach (array_diff($client->tagIds, $current) as $tagId) {
            $person->tags()->attach($tagId, ['added_by' => $by, 'created_at' => $now]);
            $added = true;
        }
        if ($client->note !== null) {
            ClientNote::query()->create(['person_id' => $person->id, 'body' => $client->note, 'created_by' => $by]);
            $added = true;
        }

        return $added;
    }
}
