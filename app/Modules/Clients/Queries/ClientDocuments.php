<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Enums\DocumentKind;
use App\Modules\Clients\Enums\DocumentState;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Support\ClientToday;
use App\Support\I18n\Translate;
use Illuminate\Support\Collection;

/**
 * Les pièces jointes d'un client et ce qu'il faut en dire : la liste du bloc Documents (les plus
 * urgentes d'abord) et les avertissements montrés en tête de fiche, au scan et à la caisse
 * (« Carte étudiant expirée le 3 déc. »).
 */
final readonly class ClientDocuments
{
    /** Une pièce qui expire dans la semaine se signale déjà au scan et à la caisse. */
    public const int WARN_DAYS = 7;

    public function __construct(
        private ClientToday $today,
    ) {}

    /**
     * Expirées, puis bientôt expirées, puis valides, puis sans date ; dans l'ordre des types.
     *
     * @return Collection<int, ClientDocument>
     */
    public function for(int $personId): Collection
    {
        $today = $this->today->date();
        $rank = array_flip(array_map(fn (DocumentState $s): string => $s->value, [DocumentState::Expired, DocumentState::Expiring, DocumentState::Valid, DocumentState::Undated]));
        $kinds = array_flip(array_map(fn (DocumentKind $k): string => $k->value, DocumentKind::cases()));

        return ClientDocument::query()->where('person_id', $personId)->latest('created_at')->latest('id')->get()
            ->sortBy(fn (ClientDocument $d): array => [$rank[$d->stateOn($today)->value], $kinds[$d->kind->value]])
            ->values();
    }

    /**
     * Les pièces à renouveler : pour chaque type, la plus récente, si elle est expirée ou expire
     * dans la semaine. Une nouvelle carte ajoutée à côté de l'ancienne fait taire l'avertissement.
     *
     * @return list<array{document: ClientDocument, text: string, expired: bool}>
     */
    public function warnings(int $personId): array
    {
        $today = $this->today->date();
        $locale = app()->getLocale();
        $latest = ClientDocument::query()->where('person_id', $personId)->whereNotNull('expires_on')->get()
            ->groupBy(fn (ClientDocument $d): string => $d->kind->value.'|'.($d->kind === DocumentKind::Other ? mb_strtolower((string) $d->label) : ''))
            ->map(fn (Collection $same): ClientDocument => $same->sortByDesc('expires_on')->firstOrFail());

        $warnings = [];
        foreach ($latest->sortBy('expires_on') as $document) {
            /** @var ClientDocument $document */
            $days = (int) $document->daysLeft($today);
            if ($days > self::WARN_DAYS) {
                continue;
            }
            $replace = [
                'document' => self::name($document),
                'date' => $document->expires_on?->settings(['locale' => $locale])->isoFormat('D MMM') ?? '',
            ];
            $warnings[] = [
                'document' => $document,
                'text' => Translate::text($days < 0 ? 'clients::clients.documents.warn_expired' : 'clients::clients.documents.warn_expiring', $replace),
                'expired' => $days < 0,
            ];
        }

        return $warnings;
    }

    /** « Carte étudiant », ou la précision pour une pièce « Autre ». */
    public static function name(ClientDocument $document): string
    {
        return $document->kind === DocumentKind::Other && $document->label !== null
            ? $document->label
            : Translate::text('clients::clients.documents.kinds.'.$document->kind->value);
    }
}
