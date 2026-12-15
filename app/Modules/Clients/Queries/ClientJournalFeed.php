<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Enums\NoteAudience;
use App\Modules\Clients\Models\CardDelivery;
use App\Modules\Clients\Models\ClientConsent;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Support\Clients\ClientJournal;
use App\Support\Clients\JournalEntry;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * Le journal d'une fiche : les notes de l'équipe, la vie de la fiche, et ce que les autres modules
 * racontent (abonnement, ventes, plus tard les passages), du plus récent au plus ancien.
 */
final readonly class ClientJournalFeed
{
    public const string ALL = 'all';

    public const string NOTES = 'notes';

    public const string RECORD = 'record';

    public function __construct(
        private ClientJournal $journal,
        private StaffDirectory $staff,
    ) {}

    /**
     * Les filtres proposés : tout, les notes, chaque source que la personne peut lire, la fiche.
     *
     * @return list<string>
     */
    public function filters(): array
    {
        $kinds = [self::ALL, self::NOTES];
        foreach ($this->journal->all() as $kind => $source) {
            if (Gate::allows($source['permission'])) {
                $kinds[] = $kind;
            }
        }
        $kinds[] = self::RECORD;

        return $kinds;
    }

    /**
     * @return list<array{at: CarbonImmutable, kind: string, icon: string, text: string, who: string|null, url: string|null, detail: string|null, note: ClientNote|null}>
     */
    public function rows(Person $person, string $filter, int $limit): array
    {
        /** @var list<array{entry: JournalEntry, note: ClientNote|null}> $items */
        $items = [];
        if (in_array($filter, [self::ALL, self::NOTES], true)) {
            $notes = ClientNote::query()->where('person_id', $person->id)
                ->visibleTo(NoteAudience::readable(), $this->actorId())
                ->latest('created_at')->latest('id')->limit($limit)->get();
            foreach ($notes as $note) {
                $icon = match (true) {
                    $note->isPinned() => 'pin',
                    $note->isReminder() => $note->done_at === null ? 'bell-ring' : 'bell',
                    default => 'message-square',
                };
                $items[] = ['entry' => new JournalEntry($note->created_at, self::NOTES, $icon, $note->body, $note->created_by, detail: $this->noteDetail($note)), 'note' => $note];
            }
        }
        foreach ($this->journal->all() as $kind => $source) {
            if ((($filter === self::ALL && $source['inAll']) || $filter === $kind) && Gate::allows($source['permission'])) {
                foreach (app($source['source'])->entries($person->id, $limit) as $entry) {
                    $items[] = ['entry' => $entry, 'note' => null];
                }
            }
        }
        if (in_array($filter, [self::ALL, self::RECORD], true)) {
            foreach ($this->record($person) as $entry) {
                $items[] = ['entry' => $entry, 'note' => null];
            }
        }

        usort($items, fn (array $a, array $b): int => $b['entry']->at <=> $a['entry']->at);
        $items = array_slice($items, 0, $limit);
        $names = $this->staff->names(array_values(array_filter(array_map(fn (array $i): ?int => $i['entry']->by, $items))));

        return array_map(fn (array $i): array => [
            'at' => $i['entry']->at,
            'kind' => $i['entry']->kind,
            'icon' => $i['entry']->icon,
            'text' => $i['entry']->text,
            'who' => $i['entry']->by === null ? null : ($names[$i['entry']->by] ?? null),
            'url' => $i['entry']->url,
            'detail' => $i['entry']->detail,
            'note' => $i['note'],
        ], $items);
    }

    /** Pour qui, et le rappel : « Pour les coachs · Rappel le 16 déc. ». */
    private function noteDetail(ClientNote $note): ?string
    {
        $locale = app()->getLocale();
        $parts = [];
        if ($note->audience !== NoteAudience::Team) {
            $parts[] = Translate::text('clients::clients.journal.for.'.$note->audience->value);
        }
        if ($note->remind_on !== null) {
            $parts[] = $note->done_at !== null
                ? Translate::text('clients::clients.journal.reminder_done')
                : Translate::text('clients::clients.journal.reminder_on', ['date' => $note->remind_on->settings(['locale' => $locale])->isoFormat('ddd D MMM')]);
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }

    /**
     * La vie de la fiche elle-même : création, photo, fiches fusionnées ici, archivage, effacement.
     *
     * @return list<JournalEntry>
     */
    private function record(Person $person): array
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('clients::clients.journal.record.'.$key, $replace);
        $entries = [new JournalEntry(
            $person->created_at, self::RECORD, 'user-plus', $t('created'), $person->created_by,
            detail: $person->source === null ? null : Translate::text('clients::clients.journal.record.source', ['source' => Translate::text('clients::clients.sources.'.$person->source->value)]),
        )];
        if ($person->photo_at !== null) {
            $entries[] = new JournalEntry($person->photo_at, self::RECORD, 'camera', $t('photo'));
        }
        foreach (Person::onlyTrashed()->where('merged_into_id', $person->id)->get() as $merged) {
            if ($merged->deleted_at !== null) {
                $entries[] = new JournalEntry($merged->deleted_at, self::RECORD, 'users', $t('merged', ['name' => $merged->fullName(), 'code' => (string) $merged->code]));
            }
        }
        // Une fiche effacée est archivée du même geste : une seule ligne, « Données effacées ».
        $archivedByErasure = $person->erased_at !== null && $person->deleted_at !== null
            && abs($person->deleted_at->diffInSeconds($person->erased_at)) <= 5;
        if ($person->deleted_at !== null && $person->merged_into_id === null && ! $archivedByErasure) {
            $entries[] = new JournalEntry($person->deleted_at, self::RECORD, 'archive', $t('archived'));
        }
        if ($person->erased_at !== null) {
            $entries[] = new JournalEntry($person->erased_at, self::RECORD, 'eraser', $t('erased'), $person->erased_by);
        }
        // Les pièces jointes, pour qui gère les clients (le coach ne les voit pas). Placées avant
        // la fiche : à la même seconde, l'ajout passe au-dessus de la création.
        $early = [];
        if (Gate::allows('clients.manage')) {
            foreach (ClientDocument::withTrashed()->where('person_id', $person->id)->get() as $doc) {
                $name = ClientDocuments::name($doc);
                $early[] = new JournalEntry($doc->created_at, self::RECORD, $doc->kind->icon(), $t('document_added', ['document' => $name]), $doc->created_by,
                    detail: $doc->expires_on === null ? null : Translate::text('clients::clients.journal.record.document_expires', ['date' => $doc->expires_on->settings(['locale' => app()->getLocale()])->isoFormat('D MMM YYYY')]));
                if ($doc->deleted_at !== null) {
                    $early[] = new JournalEntry($doc->deleted_at, self::RECORD, 'trash-2', $t('document_removed', ['document' => $name]), $doc->deleted_by);
                }
            }
        }

        // Accords donnés ou retirés, pour qui gère les clients.
        if (Gate::allows('clients.manage')) {
            foreach (ClientConsent::query()->where('person_id', $person->id)->get() as $consent) {
                $early[] = new JournalEntry($consent->recorded_at, self::RECORD, $consent->granted ? 'circle-check' : 'circle-x',
                    $t($consent->granted ? 'consent_given' : 'consent_withdrawn', ['consent' => Translate::text('clients::clients.consents.kinds.'.$consent->kind->value)]),
                    $consent->recorded_by,
                    detail: $consent->recorded_by === null ? Translate::text('clients::clients.consents.sources.'.$consent->source->value) : null);
            }
        }

        // Cartes imprimées ou envoyées (la carte se voit déjà sur la fiche, toute l'équipe le lit).
        foreach (CardDelivery::query()->where('person_id', $person->id)->get() as $delivery) {
            $early[] = new JournalEntry($delivery->created_at, self::RECORD, $delivery->method->icon(), $t('card_'.$delivery->method->value), $delivery->created_by);
        }
        if ($person->card_renewed_at !== null) {
            $early[] = new JournalEntry($person->card_renewed_at, self::RECORD, 'refresh-cw', $t('card_renewed'), $person->card_renewed_by);
        }

        return [...$early, ...$entries];
    }
}
