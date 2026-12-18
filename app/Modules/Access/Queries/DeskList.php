<?php

declare(strict_types=1);

namespace App\Modules\Access\Queries;

use App\Modules\Clients\Contracts\Clients;
use App\Support\Clients\AccessCheck;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\ClientSegment;
use App\Support\Clients\ClientSegments;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;

/**
 * La liste du jour du poste d'accueil : les clients qui ont (ou viennent d'avoir) un droit dans la
 * salle, avec ce que dirait le scan maintenant. Le poste la garde et répond avec elle quand
 * internet coupe. Une ligne : codes, empreinte du jeton, nom, prénom, ton, verdict, ligne lue par
 * l'accueil, heure d'entrée (millisecondes) si le client est en salle. Les jetons des cartes sur téléphone n'y sont qu'en empreinte.
 */
final readonly class DeskList
{
    public function __construct(
        private Clients $clients,
        private AccessRules $rules,
        private Room $room,
    ) {}

    /**
     * @return array{at: string, branch: int, exit: bool, stay: int, repeat: int, rows: list<array{0: list<string>, 1: string|null, 2: string, 3: string, 4: string, 5: string, 6: string, 7: int|null}>}
     */
    public function for(int $branchId): array
    {
        $rows = [];
        // Les clients déjà en salle : repasser leur carte hors ligne note leur sortie, pas une entrée.
        $inside = [];
        foreach ($this->room->inside($branchId) as $passage) {
            if ($passage->person_id !== null) {
                $inside[$passage->person_id] = $passage->happened_at->getTimestampMs();
            }
        }
        if (app()->bound(ClientSegments::class) && app()->bound(ClientAccess::class)) {
            foreach (array_chunk(app(ClientSegments::class)->holders(), 500) as $chunk) {
                // Sans droit ici, ou fini depuis plus d'un mois : laissé de côté (« absent de la liste »).
                $checks = array_filter(app(ClientAccess::class)->for($chunk, $branchId), fn (AccessCheck $c): bool => $c->verdict !== AccessVerdict::None
                    && ! ($c->rights() === AccessVerdict::Expired && ($c->daysAgo ?? 0) > ClientSegment::LAPSED_DAYS));
                foreach ($this->clients->roster($chunk) as $id => $entry) {
                    $check = $checks[$id] ?? null;
                    if ($check === null || $entry->codes === []) {
                        continue;
                    }
                    [$tone, $line] = self::verdict($check);
                    $rows[] = [$entry->codes, $entry->tokenHash, $entry->name, $entry->firstName, $tone, $check->verdict->value, $line, $inside[$id] ?? null];
                }
            }
        }

        return [
            'at' => CarbonImmutable::now()->toIso8601String(),
            'branch' => $branchId,
            'exit' => $this->rules->exitOnRescan($branchId),
            'stay' => $this->rules->stayMinutes($branchId),
            'repeat' => AccessRules::REPEAT_MINUTES,
            'rows' => $rows,
        ];
    }

    /**
     * Le ton (ok, no, warn) et la ligne que lit l'accueil.
     *
     * @return array{0: string, 1: string}
     */
    public static function verdict(AccessCheck $check): array
    {
        $day = fn (?CarbonImmutable $d): string => $d === null ? '' : $d->settings(['locale' => app()->getLocale()])->isoFormat('D MMMM');
        if ($check->verdict === AccessVerdict::Allowed) {
            if ($check->sessionsLeft !== null) {
                return ['ok', trans_choice('access::access.desk.sessions', $check->sessionsLeft, ['count' => $check->sessionsLeft, 'offer' => (string) $check->offerName])];
            }

            return ['ok', $check->endsOn === null
                ? (string) $check->offerName
                : Translate::text('access::access.desk.until', ['offer' => (string) $check->offerName, 'date' => $day($check->endsOn)])];
        }
        $line = match ($check->verdict) {
            AccessVerdict::Expired => Translate::text('access::access.desk.ended', ['date' => $day($check->endsOn)]),
            AccessVerdict::OffHours => Translate::text('access::access.desk.hours', ['hours' => (string) $check->hours]),
            default => Translate::text('access::access.reasons.'.$check->verdict->value),
        };

        return [$check->verdict === AccessVerdict::OffHours ? 'warn' : 'no', $line];
    }
}
