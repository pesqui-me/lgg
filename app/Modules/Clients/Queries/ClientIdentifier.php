<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Data\ClientHint;
use App\Modules\Clients\Data\ClientMatch;
use App\Modules\Clients\Enums\ImportField;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Support\ImportValues;
use App\Modules\Clients\Support\Phone;

/**
 * Retrouve les fiches des lignes d'un fichier repris d'un autre logiciel, en peu de requêtes :
 * d'abord par code (NOGYM ou ancien code nogymv2), puis par téléphone avec le même nom, puis par
 * nom seul. Le nom se compare mot à mot, sans ordre ni accents ni majuscules (« MENSAH Koffi » =
 * « Koffi Mensah ») ; ce qui est entre parenthèses (« (MJ) ») est ignoré. Les fiches fusionnées,
 * ou effacées n'entrent pas en compte.
 */
final class ClientIdentifier
{
    private const int CHUNK = 1000;

    /**
     * @param  array<int|string, ClientHint>  $hints
     * @return array<int|string, ClientMatch>
     */
    public function identify(array $hints): array
    {
        $codes = [];
        $phones = [];
        $names = [];
        foreach ($hints as $hint) {
            if (($code = self::code($hint->code)) !== null) {
                $codes[$code] = true;
            }
            if (($key = Phone::key($hint->phone)) !== null) {
                $phones[$key] = true;
            }
            if (($name = self::nameKey($hint->name)) !== null) {
                $names[$name] = true;
            }
        }

        $byCode = $this->byCode(array_keys($codes));
        $byPhone = $this->byPhone(array_keys($phones));
        $byName = $this->byName($names);

        $matches = [];
        foreach ($hints as $key => $hint) {
            $matches[$key] = $this->match($hint, $byCode, $byPhone, $byName);
        }

        return $matches;
    }

    /** « Koffi  MENSAH (MJ) » → « koffi mensah » ; null sans au moins un mot. */
    public static function nameKey(?string $name): ?string
    {
        $words = array_values(array_unique(array_filter(explode(' ', ImportField::simplify((string) $name)), fn (string $w): bool => $w !== '')));
        if ($words === []) {
            return null;
        }
        sort($words);

        return implode(' ', $words);
    }

    /**
     * @param  array<string, int>  $byCode
     * @param  array<string, list<array{int, string, string}>>  $byPhone
     * @param  array<string, list<int>>  $byName
     */
    private function match(ClientHint $hint, array $byCode, array $byPhone, array $byName): ClientMatch
    {
        $code = self::code($hint->code);
        if ($code !== null && isset($byCode[$code])) {
            return new ClientMatch([$byCode[$code]], ClientMatch::CODE);
        }

        $key = Phone::key($hint->phone);
        if ($key !== null && isset($byPhone[$key])) {
            // Un téléphone partagé (parents, couple) : seulement la fiche qui porte le même nom.
            $same = $hint->name === null || trim($hint->name) === ''
                ? $byPhone[$key]
                : array_values(array_filter($byPhone[$key], fn (array $p): bool => ImportValues::sameName($p[1], $p[2], '', (string) $hint->name)));
            if ($same !== []) {
                return new ClientMatch(array_values(array_unique(array_map(fn (array $p): int => $p[0], $same))), ClientMatch::PHONE);
            }
        }

        $name = self::nameKey($hint->name);
        if ($name !== null && isset($byName[$name])) {
            return new ClientMatch($byName[$name], ClientMatch::NAME);
        }

        return new ClientMatch([], ClientMatch::NONE);
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, int>
     */
    private function byCode(array $codes): array
    {
        $found = [];
        foreach (array_chunk($codes, self::CHUNK) as $chunk) {
            $people = Person::query()->whereNull('merged_into_id')->whereNull('erased_at')
                ->where(fn ($q) => $q->whereIn('code', $chunk)->orWhereIn('legacy_code', $chunk))
                ->get(['id', 'code', 'legacy_code']);
            foreach ($people as $person) {
                // Le code NOGYM passe avant un ancien code identique.
                $found[mb_strtoupper((string) $person->code)] = (int) $person->id;
                if ($person->legacy_code !== null) {
                    $found[mb_strtoupper((string) $person->legacy_code)] ??= (int) $person->id;
                }
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, list<array{int, string, string}>>
     */
    private function byPhone(array $keys): array
    {
        $found = [];
        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            $people = Person::query()->whereNull('merged_into_id')->whereNull('erased_at')
                ->whereIn('phone_key', $chunk)
                ->orderBy('id')
                ->get(['id', 'first_name', 'last_name', 'phone_key']);
            foreach ($people as $person) {
                $found[(string) $person->phone_key][] = [(int) $person->id, (string) $person->first_name, (string) $person->last_name];
            }
        }

        return $found;
    }

    /**
     * Toutes les fiches sont relues une fois, par paquets : un nom ne s'indexe pas sans ordre.
     *
     * @param  array<string, true>  $wanted
     * @return array<string, list<int>>
     */
    private function byName(array $wanted): array
    {
        if ($wanted === []) {
            return [];
        }
        $found = [];
        Person::query()->whereNull('merged_into_id')->whereNull('erased_at')
            ->select(['id', 'first_name', 'last_name'])
            ->orderBy('id')
            ->chunkById(self::CHUNK, function ($people) use ($wanted, &$found): void {
                foreach ($people as $person) {
                    $key = self::nameKey($person->first_name.' '.$person->last_name);
                    if ($key !== null && isset($wanted[$key])) {
                        $found[$key][] = (int) $person->id;
                    }
                }
            });

        return $found;
    }

    private static function code(?string $code): ?string
    {
        $code = mb_strtoupper(trim((string) $code));

        return $code === '' ? null : $code;
    }
}
