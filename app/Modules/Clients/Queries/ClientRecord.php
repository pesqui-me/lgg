<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Enums\ConsentKind;
use App\Modules\Clients\Enums\NoteAudience;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Support\ClientPhoto;
use App\Modules\Clients\Support\ClientToday;
use App\Modules\Clients\Support\Phone;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\I18n\Translate;
use Carbon\CarbonInterface;

/**
 * Le dossier complet d'un client, tel qu'on le lui remet quand il le demande : son identité, ses
 * accords et leur historique, les notes de l'équipe à son sujet, ses pièces jointes et toute
 * l'histoire de sa fiche (ventes, abonnements, cartes…). Rien de ce que NOGYM garde sur lui n'est
 * laissé de côté.
 */
final readonly class ClientRecord
{
    public function __construct(
        private ClientConsents $consents,
        private ClientJournalFeed $journal,
        private StaffDirectory $staff,
        private Branches $branches,
        private Settings $settings,
        private ClientToday $today,
    ) {}

    /**
     * @return array{
     *     person: Person,
     *     photo: string|null,
     *     identity: list<array{label: string, value: string}>,
     *     consents: list<array{label: string, granted: bool, detail: string}>,
     *     consentHistory: list<array{at: string, text: string, who: string}>,
     *     notes: list<array{at: string, body: string, detail: string, who: string}>,
     *     documents: list<array{name: string, added: string, expires: string, state: string}>,
     *     history: list<array{at: string, text: string, detail: string|null, who: string|null}>,
     * }
     */
    public function for(Person $person): array
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('clients::clients.record.'.$key, $replace);
        $staffIds = [];

        $states = $this->consents->current($person->id);
        $history = $this->consents->history($person->id);
        $notes = ClientNote::withTrashed()->where('person_id', $person->id)->orderByDesc('created_at')->orderByDesc('id')->get();
        $documents = ClientDocument::withTrashed()->where('person_id', $person->id)->orderByDesc('created_at')->get();
        foreach ($history as $row) {
            $staffIds[] = $row->recorded_by;
        }
        foreach ($notes as $note) {
            $staffIds[] = $note->created_by;
        }
        $staffIds[] = $person->created_by;
        $names = $this->staff->names(array_values(array_unique(array_filter($staffIds, fn (?int $id): bool => $id !== null))));
        $who = fn (?int $id, string $fallback = '—'): string => $id !== null && isset($names[$id]) ? $names[$id] : $fallback;

        $consents = [];
        foreach (ConsentKind::cases() as $kind) {
            $state = $states[$kind->value];
            $consents[] = [
                'label' => Translate::text('clients::clients.consents.kinds.'.$kind->value),
                'granted' => $state['granted'],
                // « Oui · depuis le 14 déc. 2026 », « Non · pas encore demandé ».
                'detail' => $state['at'] === null
                    ? $t($kind->byDefault() ? 'consent_default' : 'consent_not_asked')
                    : $t('consent_since', ['date' => $this->day($state['at'])]),
            ];
        }

        return [
            'person' => $person,
            'photo' => ClientPhoto::url($person),
            'identity' => $this->identity($person, $who),
            'consents' => $consents,
            'consentHistory' => array_map(fn ($row): array => [
                'at' => $this->moment($row->recorded_at),
                'text' => Translate::text('clients::clients.journal.record.'.($row->granted ? 'consent_given' : 'consent_withdrawn'), [
                    'consent' => Translate::text('clients::clients.consents.kinds.'.$row->kind->value),
                ]),
                'who' => $who($row->recorded_by, Translate::text('clients::clients.consents.sources.'.$row->source->value)),
            ], $history),
            'notes' => array_values($notes->map(fn (ClientNote $note): array => [
                'at' => $this->moment($note->created_at),
                'body' => $note->body,
                'detail' => implode(' · ', array_filter([
                    $note->audience === NoteAudience::Team ? null : Translate::text('clients::clients.journal.for.'.$note->audience->value),
                    $note->remind_on === null ? null : Translate::text('clients::clients.journal.reminder_on', ['date' => $this->date($note->remind_on)]),
                    $note->deleted_at === null ? null : $t('note_deleted', ['date' => $this->day($note->deleted_at)]),
                ])),
                'who' => $who($note->created_by),
            ])->all()),
            'documents' => array_values($documents->map(fn (ClientDocument $doc): array => [
                'name' => ClientDocuments::name($doc),
                'added' => $this->day($doc->created_at),
                'expires' => $doc->expires_on === null ? '—' : $this->date($doc->expires_on),
                'state' => $doc->deleted_at === null ? $t('document_kept') : $t('document_removed', ['date' => $this->day($doc->deleted_at)]),
            ])->all()),
            'history' => array_values(array_map(fn (array $row): array => [
                'at' => $this->moment($row['at']),
                'text' => $row['text'],
                'detail' => $row['detail'],
                'who' => $row['who'],
            ], array_filter(
                $this->journal->rows($person, ClientJournalFeed::ALL, 5000),
                fn (array $row): bool => $row['kind'] !== ClientJournalFeed::NOTES,
            ))),
        ];
    }

    /**
     * @param  callable(int|null, string=): string  $who
     * @return list<array{label: string, value: string}>
     */
    private function identity(Person $person, callable $who): array
    {
        $f = fn (string $key): string => Translate::text('clients::clients.fields.'.$key);
        $t = fn (string $key, array $replace = []): string => Translate::text('clients::clients.record.'.$key, $replace);
        $prefix = (string) $this->settings->get('clients.phone_prefix');
        $convention = $person->convention;
        $referrer = $person->referrer_id === null ? null : Person::withTrashed()->find($person->referrer_id);
        $tags = $person->tags()->get()->map(fn ($tag): string => $tag->name->in())->all();
        $branch = $person->home_branch_id === null ? null : ($this->branches->names()[$person->home_branch_id] ?? null);
        $emergency = trim(implode(' · ', array_filter([$person->emergency_name, $person->emergency_phone === null ? null : Phone::display($person->emergency_phone, $prefix)])));

        $rows = [
            [$t('code'), (string) $person->code],
            [$t('legacy_code'), $person->legacy_code],
            [$f('first_name'), $person->first_name],
            [$f('last_name'), $person->last_name],
            [$f('phone'), $person->phone === null ? null : Phone::display($person->phone, $prefix)],
            [$f('email'), $person->email],
            [$f('birth_date'), $person->birth_date === null ? null : $this->date($person->birth_date)],
            [$f('gender'), $person->gender === null ? null : Translate::text('clients::clients.genders.'.$person->gender->value)],
            [$t('emergency'), $emergency === '' ? null : $emergency],
            [$f('home_branch'), $branch],
            [$t('convention'), $convention === null ? null : trim($convention->name->in().($person->convention_ref === null ? '' : ' · '.$person->convention_ref))],
            [$t('tags'), $tags === [] ? null : implode(', ', $tags)],
            [$t('source'), $person->source === null ? null : Translate::text('clients::clients.sources.'.$person->source->value)],
            [$f('referrer'), $referrer === null ? null : trim($referrer->fullName().' · '.$referrer->code)],
            [$f('notes'), $person->notes],
            [$t('photo'), $person->photo_at === null ? $t('photo_none') : $t('photo_taken', ['date' => $this->day($person->photo_at)])],
            [$t('created'), $t('created_on', ['date' => $this->day($person->created_at), 'who' => $who($person->created_by, $t('created_unknown'))])],
            [$t('archived'), $person->deleted_at === null ? null : $this->day($person->deleted_at)],
        ];

        return array_values(array_map(
            fn (array $row): array => ['label' => $row[0], 'value' => (string) $row[1]],
            array_filter($rows, fn (array $row): bool => $row[1] !== null && $row[1] !== ''),
        ));
    }

    private function day(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone($this->today->zone())->locale(app()->getLocale())->isoFormat('D MMM YYYY');
    }

    /** Une date sans heure (naissance, échéance) : pas de changement de fuseau. */
    private function date(CarbonInterface $date): string
    {
        return $date->copy()->locale(app()->getLocale())->isoFormat('D MMM YYYY');
    }

    private function moment(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone($this->today->zone())->locale(app()->getLocale())->isoFormat('D MMM YYYY · HH:mm');
    }
}
