<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Data\ImportedClient;
use App\Modules\Clients\Enums\DuplicateMode;
use App\Modules\Clients\Enums\ImportField;
use App\Modules\Clients\Enums\ImportOutcome;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientImport;
use App\Modules\Clients\Models\ClientImportRow;
use App\Modules\Clients\Support\ImportLookups;
use App\Modules\Clients\Support\ImportRowReader;
use App\Modules\Clients\Support\ImportValues;
use App\Modules\Organization\Contracts\Branches;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Vérifie chaque ligne d'un import avant que rien ne soit créé : prête, déjà dans NOGYM (même
 * ancien code, même nom et naissance, ou même téléphone ou e-mail avec le même nom) ou à corriger
 * (sans nom, sans contact, en double dans le fichier). Un téléphone ou un e-mail déjà porté par
 * quelqu'un d'autre (une famille) ne bloque pas : la fiche est créée à part, avec une remarque.
 * Se relance à chaque changement de colonne ou de choix.
 */
final readonly class AnalyzeClientImport
{
    private const int CHUNK = 1000;

    public function __construct(
        private ImportRowReader $reader,
        private Branches $branches,
    ) {}

    /**
     * @param  array<string, int>|null  $mapping  champ → colonne ; null garde les colonnes actuelles
     */
    public function handle(ClientImport $import, ?array $mapping = null, ?DuplicateMode $duplicates = null): void
    {
        if ($import->started_at !== null) {
            throw ClientRefused::because('import_started');
        }

        if ($mapping !== null) {
            $import->mapping = self::checkedMapping($mapping, count($import->headers));
        }
        if ($duplicates !== null) {
            $import->duplicates = $duplicates;
        }
        $import->save();

        $lookups = ImportLookups::load($this->branches, $import->branch_id);
        $known = self::existing();
        $seen = [];

        $import->rows()->orderBy('id')->chunkById(self::CHUNK, function (Collection $rows) use ($import, $lookups, $known, &$seen): void {
            $updates = [];
            /** @var ClientImportRow $row */
            foreach ($rows as $row) {
                $updates[$row->id] = $this->check($import, $row, $lookups, $known, $seen);
            }
            DB::transaction(function () use ($updates): void {
                foreach ($updates as $id => $values) {
                    ClientImportRow::query()->whereKey($id)->update($values);
                }
            });
        });
    }

    /**
     * @param  array<string, array<string, list<array{0: int, 1: string, 2: string}>>>  $known
     * @param  array<string, array<string, list<array{0: int, 1: string, 2: string}>>>  $seen
     * @return array<string, mixed>
     */
    private function check(ClientImport $import, ClientImportRow $row, ImportLookups $lookups, array $known, array &$seen): array
    {
        $result = ['outcome' => ImportOutcome::Ready->value, 'problem' => null, 'detail' => null, 'warnings' => null, 'person_id' => null];

        try {
            $client = $this->reader->read($import, $row->cells, $lookups);
        } catch (ClientRefused $e) {
            return ['outcome' => ImportOutcome::Error->value, 'problem' => $e->reason] + $result;
        }
        $warnings = $client->warnings;
        $first = (string) $client->data['first_name'];
        $last = (string) $client->data['last_name'];

        $keys = self::keys($client);
        $person = self::match($known, $keys, $first, $last);
        $line = self::match($seen, $keys, $first, $last);
        if ($person === null && $line === null) {
            foreach (['phone', 'email'] as $kind) {
                if (isset($keys[$kind]) && (isset($known[$kind][$keys[$kind]]) || isset($seen[$kind][$keys[$kind]]))) {
                    $warnings[] = 'shared_'.$kind;
                }
            }
        }
        $result['warnings'] = $warnings === [] ? null : json_encode($warnings, JSON_THROW_ON_ERROR);

        if ($person !== null) {
            return ['outcome' => ImportOutcome::Duplicate->value, 'problem' => 'duplicate_'.$person[0], 'person_id' => $person[1]] + $result;
        }
        if ($line !== null) {
            return ['outcome' => ImportOutcome::Error->value, 'problem' => 'duplicate_in_file', 'detail' => (string) $line[1]] + $result;
        }
        foreach ($keys as $kind => $key) {
            $seen[$kind][$key][] = [$row->line, $first, $last];
        }

        return $result;
    }

    /**
     * La première entrée désignée par une clé, de la plus sûre à la moins sûre : l'ancien code et
     * le nom avec la naissance suffisent ; un téléphone ou un e-mail demande aussi le même nom.
     *
     * @param  array<string, array<string, list<array{0: int, 1: string, 2: string}>>>  $index
     * @param  array<string, string>  $keys
     * @return array{0: string, 1: int}|null [clé, fiche ou ligne]
     */
    private static function match(array $index, array $keys, string $first, string $last): ?array
    {
        foreach ($keys as $kind => $key) {
            foreach ($index[$kind][$key] ?? [] as [$id, $otherFirst, $otherLast]) {
                if (in_array($kind, ['code', 'name'], true) || ImportValues::sameName($first, $last, $otherFirst, $otherLast)) {
                    return [$kind, $id];
                }
            }
        }

        return null;
    }

    /**
     * Les clés qui désignent une même personne, de la plus sûre à la moins sûre.
     *
     * @return array<string, string>
     */
    public static function keys(ImportedClient $client): array
    {
        $keys = [];
        if ($client->legacyCode !== null) {
            $keys['code'] = $client->legacyCode;
        }
        if (is_string($client->data['phone_key'] ?? null)) {
            $keys['phone'] = $client->data['phone_key'];
        }
        if (is_string($client->data['email'] ?? null)) {
            $keys['email'] = $client->data['email'];
        }
        if (is_string($client->data['birth_date'] ?? null)) {
            $keys['name'] = self::nameKey((string) $client->data['first_name'], (string) $client->data['last_name'], $client->data['birth_date']);
        }

        return $keys;
    }

    public static function nameKey(string $first, string $last, string $birthDate): string
    {
        return mb_strtolower(trim($first)).'|'.mb_strtolower(trim($last)).'|'.substr($birthDate, 0, 10);
    }

    /**
     * Toutes les fiches de NOGYM (archivées comprises, fusionnées exclues), indexées par clé.
     *
     * @return array<string, array<string, list<array{0: int, 1: string, 2: string}>>>
     */
    private static function existing(): array
    {
        $known = [];
        $people = DB::table('people')->whereNull('merged_into_id')->orderBy('id')
            ->select(['id', 'code', 'legacy_code', 'phone_key', 'email', 'first_name', 'last_name', 'birth_date']);
        foreach ($people->cursor() as $person) {
            $entry = [(int) $person->id, (string) $person->first_name, (string) $person->last_name];
            foreach ([$person->code, $person->legacy_code] as $code) {
                if (is_string($code) && $code !== '') {
                    $known['code'][mb_strtoupper($code)][] = $entry;
                }
            }
            if (is_string($person->phone_key) && $person->phone_key !== '') {
                $known['phone'][$person->phone_key][] = $entry;
            }
            if (is_string($person->email) && $person->email !== '') {
                $known['email'][mb_strtolower($person->email)][] = $entry;
            }
            if (is_string($person->birth_date) && $person->birth_date !== '') {
                $known['name'][self::nameKey($entry[1], $entry[2], $person->birth_date)][] = $entry;
            }
        }

        return $known;
    }

    /**
     * Un champ par colonne et une colonne par champ ; les champs inconnus sont ignorés.
     *
     * @param  array<string, int>  $mapping
     * @return array<string, int>
     */
    private static function checkedMapping(array $mapping, int $columns): array
    {
        $clean = [];
        $used = [];
        foreach ($mapping as $field => $column) {
            if (ImportField::tryFrom((string) $field) === null || $column < 0 || $column >= $columns) {
                continue;
            }
            if (isset($used[$column])) {
                throw ClientRefused::because('import_column_twice');
            }
            $used[$column] = true;
            $clean[(string) $field] = $column;
        }

        return $clean;
    }
}
