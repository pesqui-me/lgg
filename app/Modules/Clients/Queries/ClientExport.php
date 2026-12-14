<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Enums\ConsentKind;
use App\Modules\Clients\Enums\ImportField;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Support\Phone;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Clients\ClientStatuses;
use App\Support\I18n\Translate;

/**
 * Les lignes de l'export de la liste des clients. Les colonnes portent les noms du modèle
 * d'import : le fichier se réimporte tel quel (dans NOGYM ou dans un autre club), le code NOGYM
 * devenant l'ancien code. Les dates sont écrites AAAA-MM-JJ, sans ambiguïté.
 */
final readonly class ClientExport
{
    public function __construct(
        private ClientListing $listing,
        private ClientConsents $consents,
        private Branches $branches,
        private Settings $settings,
    ) {}

    /**
     * @return list<string>
     */
    public function header(): array
    {
        $field = fn (ImportField $f): string => Translate::text('clients::clients.import.fields.'.$f->value);
        $column = fn (string $key): string => Translate::text('clients::clients.export.columns.'.$key);

        return [
            $column('code'),
            $field(ImportField::FirstName),
            $field(ImportField::LastName),
            $field(ImportField::Phone),
            $field(ImportField::Email),
            $field(ImportField::BirthDate),
            $field(ImportField::Gender),
            $field(ImportField::Branch),
            $field(ImportField::EmergencyName),
            $field(ImportField::EmergencyPhone),
            $field(ImportField::Convention),
            $field(ImportField::Tags),
            $field(ImportField::JoinedOn),
            $column('legacy_code'),
            $column('status'),
            $column('photo'),
            ...array_map(fn (ConsentKind $k): string => Translate::text('clients::clients.consents.kinds.'.$k->value), ConsentKind::cases()),
        ];
    }

    /**
     * @param  array<string, list<int>>  $segments
     * @return \Generator<int, list<string>>
     */
    public function rows(string $filter, string $search, string $sort, array $segments, ?int $branchId): \Generator
    {
        $prefix = (string) $this->settings->get('clients.phone_prefix');
        $branches = $this->branches->names();
        $yes = Translate::text('clients::clients.export.yes');
        $no = Translate::text('clients::clients.export.no');
        $statuses = app()->bound(ClientStatuses::class) ? app(ClientStatuses::class) : null;

        foreach ($this->listing->chunks($filter, $search, $sort, $segments) as $people) {
            $ids = array_values($people->map(fn (Person $p): int => $p->id)->all());
            $consents = $this->consents->many($ids);
            $status = $statuses?->for($ids, $branchId) ?? [];
            foreach ($people as $person) {
                yield [
                    (string) $person->code,
                    $person->first_name,
                    $person->last_name,
                    $person->phone === null ? '' : Phone::display($person->phone, $prefix),
                    (string) $person->email,
                    $person->birth_date?->format('Y-m-d') ?? '',
                    $person->gender === null ? '' : Translate::text('clients::clients.genders.'.$person->gender->value),
                    $person->home_branch_id === null ? '' : ($branches[$person->home_branch_id] ?? ''),
                    (string) $person->emergency_name,
                    $person->emergency_phone === null ? '' : Phone::display($person->emergency_phone, $prefix),
                    $person->convention === null ? '' : $person->convention->name->in(),
                    $person->tags->map(fn ($tag): string => $tag->name->in())->implode(', '),
                    $person->created_at->format('Y-m-d'),
                    (string) $person->legacy_code,
                    isset($status[$person->id]) ? $status[$person->id]->label : '',
                    $person->photo_path === null ? $no : $yes,
                    ...array_map(fn (ConsentKind $k): string => $consents[$person->id][$k->value]['granted'] ? $yes : $no, ConsentKind::cases()),
                ];
            }
        }
    }
}
