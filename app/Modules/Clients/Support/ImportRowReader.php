<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

use App\Modules\Clients\Actions\AddClientNote;
use App\Modules\Clients\Actions\NormalizeClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ImportedClient;
use App\Modules\Clients\Enums\ImportField;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientImport;
use Carbon\CarbonImmutable;

/**
 * Transforme une ligne de fichier en fiche prête à créer. Ce qui empêche la fiche (pas de nom,
 * aucun moyen de contact) refuse la ligne ; une valeur illisible (date, e-mail, genre…) est
 * seulement écartée, avec un avertissement, pour ne pas perdre le client pour si peu.
 */
final readonly class ImportRowReader
{
    public const string CODE_PATTERN = '/^[A-Z0-9][A-Z0-9._\-\/]{0,31}$/';

    public function __construct(private NormalizeClient $normalize) {}

    /**
     * @param  list<string>  $cells
     *
     * @throws ClientRefused la ligne ne peut pas devenir une fiche
     */
    public function read(ClientImport $import, array $cells, ImportLookups $lookups): ImportedClient
    {
        $cell = function (ImportField $field) use ($import, $cells): string {
            $column = $import->column($field);

            return $column === null ? '' : trim((string) ($cells[$column] ?? ''));
        };
        $warnings = [];

        [$first, $last] = $this->names($cell);
        if ($first === '' || $last === '') {
            throw ClientRefused::because('name_required');
        }

        $phone = $this->phone($cell(ImportField::Phone), $cell(ImportField::PhonePrefix), $warnings, 'phone_invalid');
        $emergencyPhone = $this->phone($cell(ImportField::EmergencyPhone), $cell(ImportField::PhonePrefix), $warnings, 'emergency_phone_invalid');

        $email = mb_strtolower($cell(ImportField::Email));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $warnings[] = 'email_invalid';
            $email = '';
        }

        $birth = ImportValues::date($cell(ImportField::BirthDate));
        if ($birth === false || ($birth !== null && ($birth->year < 1900 || $birth->isFuture()))) {
            $warnings[] = 'birth_date_invalid';
            $birth = null;
        }

        $gender = ImportValues::gender($cell(ImportField::Gender));
        if ($gender === false) {
            $warnings[] = 'gender_unknown';
            $gender = null;
        }

        $branchId = $lookups->defaultBranchId;
        $branch = ImportField::simplify($cell(ImportField::Branch));
        if ($branch !== '') {
            if (isset($lookups->branches[$branch])) {
                $branchId = $lookups->branches[$branch];
            } else {
                $warnings[] = 'branch_unknown';
            }
        }

        $legacy = mb_strtoupper((string) preg_replace('/\s+/u', '', $cell(ImportField::LegacyCode)));
        if ($legacy !== '' && preg_match(self::CODE_PATTERN, $legacy) !== 1) {
            $warnings[] = 'code_invalid';
            $legacy = '';
        }

        $conventionId = null;
        $convention = ImportField::simplify($cell(ImportField::Convention));
        if ($convention !== '') {
            $conventionId = $lookups->conventions[$convention] ?? null;
            if ($conventionId === null) {
                $warnings[] = 'convention_unknown';
            }
        }

        $tagIds = [];
        foreach (ImportValues::list($cell(ImportField::Tags)) as $name) {
            $id = $lookups->tags[ImportField::simplify($name)] ?? null;
            if ($id === null) {
                $warnings[] = 'tag_unknown';
            } else {
                $tagIds[] = $id;
            }
        }

        $joined = ImportValues::date($cell(ImportField::JoinedOn));
        if ($joined === false || ($joined !== null && $joined->isFuture())) {
            $warnings[] = 'joined_invalid';
            $joined = null;
        }

        $note = $cell(ImportField::Note);
        if (mb_strlen($note) > AddClientNote::MAX_LENGTH) {
            $warnings[] = 'note_cut';
            $note = mb_substr($note, 0, AddClientNote::MAX_LENGTH);
        }

        // Mêmes règles qu'à l'inscription : nom, et au moins un téléphone ou un e-mail.
        $data = $this->normalize->handle(new ClientInput(
            firstName: $first,
            lastName: $last,
            phone: $phone,
            email: $email === '' ? null : $email,
            birthDate: $birth,
            gender: $gender,
            homeBranchId: $branchId,
            emergencyName: $cell(ImportField::EmergencyName),
            emergencyPhone: $emergencyPhone,
        ));

        return new ImportedClient(
            data: $data,
            legacyCode: $legacy === '' ? null : $legacy,
            conventionId: $conventionId,
            tagIds: array_values(array_unique($tagIds)),
            note: $note === '' ? null : $note,
            // Inscrit ce jour-là, à midi dans le fuseau du club : la date ne glisse pas d'un jour.
            joinedAt: $joined === null ? null : CarbonImmutable::create($joined->year, $joined->month, $joined->day, 12, 0, 0, $lookups->zone)?->utc(),
            warnings: array_values(array_unique($warnings)),
        );
    }

    /**
     * @param  callable(ImportField): string  $cell
     * @return array{0: string, 1: string}
     */
    private function names(callable $cell): array
    {
        $first = $cell(ImportField::FirstName);
        $last = $cell(ImportField::LastName);
        if ($first !== '' && $last !== '') {
            return [$first, $last];
        }

        $full = $cell(ImportField::FullName);
        $reversed = false;
        if ($full === '') {
            $full = $cell(ImportField::FullNameReversed);
            $reversed = true;
        }
        if ($full !== '') {
            [$splitFirst, $splitLast] = ImportValues::splitName($full, $reversed);

            return [$first !== '' ? $first : $splitFirst, $last !== '' ? $last : $splitLast];
        }

        return [$first, $last];
    }

    /**
     * Un numéro par fiche : le premier numéro valable d'une cellule qui en contient plusieurs
     * (« 97 / 66 12 34 56 » garde le second). L'indicatif d'une colonne à part s'ajoute s'il
     * n'est pas déjà dans le numéro.
     *
     * @param  list<string>  $warnings
     */
    private function phone(string $raw, string $prefix, array &$warnings, string $warning): ?string
    {
        if ($raw === '') {
            return null;
        }
        $parts = ImportValues::list($raw);
        $number = null;
        foreach ($parts as $part) {
            $length = strlen((string) preg_replace('/\D+/', '', $part));
            if ($length >= 8 && $length <= 15) {
                $number = $part;
                break;
            }
        }
        if ($number === null) {
            $warnings[] = $warning;

            return null;
        }
        if (count($parts) > 1) {
            $warnings[] = 'phone_extra';
        }

        $digits = (string) preg_replace('/\D+/', '', $number);
        $prefixDigits = (string) preg_replace('/\D+/', '', $prefix);
        $international = str_starts_with(trim($number), '+') || str_starts_with(trim($number), '00');
        if ($prefixDigits !== '' && ! $international) {
            $already = str_starts_with($digits, $prefixDigits) && strlen($digits) - strlen($prefixDigits) >= 8;

            return '+'.($already ? $digits : $prefixDigits.$digits);
        }

        return $number;
    }
}
