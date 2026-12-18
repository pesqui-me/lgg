<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Events\OfflineChecks;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\Room;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\EntrySource;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\Route;

/**
 * Au retour du réseau, le poste d'accueil envoie les passages qu'il a vérifiés hors ligne, à leur
 * heure. Une entrée passe par les droits d'accès (la séance d'un carnet est comptée maintenant) ;
 * si le serveur ne la permet plus (client bloqué, droit changé entre-temps), elle est notée quand
 * même, « à vérifier », et le gérant est prévenu : le client est déjà en salle. Un passage déjà
 * reçu n'est jamais noté deux fois. Une ligne vide : rien à ajouter à ce que le poste a dit.
 */
final readonly class SyncOfflinePassages
{
    /** Passages acceptés par envoi. */
    public const int MAX = 500;

    /** Un passage plus vieux que ce délai est noté à l'heure limite (horloge du poste fausse). */
    public const int MAX_AGE_HOURS = 48;

    public const array LOCAL = ['in', 'out', 'refused', 'unknown'];

    public function __construct(
        private Clients $clients,
        private ClientEntries $entries,
        private ClientAccess $access,
        private Room $room,
        private RecordExit $exit,
        private Branches $branches,
    ) {}

    /**
     * @param  list<array{id: string, code: string, at: int, local: string, verdict?: string|null}>  $passages  heure en millisecondes (horloge du poste)
     * @return array{results: array<string, array{state: string, line: string}>, sent: int, counted: int, check: int}
     */
    public function handle(int $branchId, array $passages, ?int $by = null): array
    {
        $results = [];
        $counted = 0;
        $checks = [];
        $now = CarbonImmutable::now();
        foreach (array_slice($passages, 0, self::MAX) as $p) {
            $id = mb_substr($p['id'], 0, 40);
            if ($id === '' || isset($results[$id])) {
                continue;
            }
            if (Passage::query()->withoutGlobalScope('branch')->where('offline_id', $id)->exists()) {
                $results[$id] = ['state' => 'ok', 'line' => ''];

                continue;
            }
            $at = CarbonImmutable::createFromTimestampMs($p['at']);
            $at = $at->greaterThan($now) ? $now : ($at->lessThan($now->subHours(self::MAX_AGE_HOURS)) ? $now->subHours(self::MAX_AGE_HOURS) : $at);
            $code = mb_strtoupper(trim(mb_substr($p['code'], 0, 160)));
            $client = $code === '' ? null : ($this->clients->find($code) ?? $this->clients->find((string) preg_replace('/[\s-]+/', '', $code)));
            $stamp = ['offline_id' => $id, 'synced_at' => $now];

            $results[$id] = match ($p['local']) {
                'in' => $this->entrance($client, $code, $branchId, $at, $stamp, $by, $counted, $checks),
                'out' => $this->leave($client, $branchId, $at, $stamp, $by),
                default => $this->refusal($client, $code, $branchId, $at, $stamp, $p['verdict'] ?? null, $by),
            };
        }

        if ($checks !== []) {
            event(new OfflineChecks(
                $branchId,
                $this->branches->names([$branchId])[$branchId] ?? '',
                count($checks),
                implode(', ', array_slice($checks, 0, 3)).(count($checks) > 3 ? '…' : ''),
                Route::has('access.index') ? route('access.index', ['tab' => 'log', 'filter' => 'offline']) : '',
            ));
        }

        return [
            'results' => $results,
            'sent' => count($results),
            'counted' => $counted,
            'check' => count($checks),
        ];
    }

    /**
     * @param  array{offline_id: string, synced_at: CarbonImmutable}  $stamp
     * @param  list<string>  $checks
     * @return array{state: string, line: string}
     */
    private function entrance(?ClientCard $client, string $code, int $branchId, CarbonImmutable $at, array $stamp, ?int $by, int &$counted, array &$checks): array
    {
        if ($client === null) {
            $this->create($branchId, null, PassageKind::Unknown, $code, 'unknown', $at, $stamp, $by);
            $checks[] = $code;

            return ['state' => 'check', 'line' => $this->t('unknown')];
        }

        try {
            $entry = $this->entries->enter($client->id, $branchId, EntrySource::Scan, $by);
        } catch (DomainException $e) {
            $verdict = $this->access->for([$client->id], $branchId)[$client->id]->verdict ?? AccessVerdict::None;
            $passage = $this->create($branchId, $client->id, PassageKind::In, $code, Passage::OFFLINE_CHECK, $at, $stamp, $by);
            $passage->forceFill(['verdict' => $verdict->value, 'note' => mb_substr($e->getMessage(), 0, 200)])->save();
            $checks[] = $client->name;

            return ['state' => 'check', 'line' => $this->t('check', ['why' => $e->getMessage()])];
        }
        if ($entry->repeat) {
            return ['state' => 'ok', 'line' => $this->t('already')];
        }
        Passage::query()->withoutGlobalScope('branch')->where('entry_id', $entry->id)->update(['happened_at' => $at] + $stamp);
        if ($entry->counted) {
            $counted++;

            return ['state' => 'ok', 'line' => trans_choice('access::access.desk.sync.counted', (int) $entry->sessionsLeft, ['count' => (int) $entry->sessionsLeft])];
        }

        return ['state' => 'ok', 'line' => ''];
    }

    /**
     * @param  array{offline_id: string, synced_at: CarbonImmutable}  $stamp
     * @return array{state: string, line: string}
     */
    private function leave(?ClientCard $client, int $branchId, CarbonImmutable $at, array $stamp, ?int $by): array
    {
        if ($client !== null && $this->room->entranceOf($client->id, $branchId) !== null) {
            try {
                $this->exit->handle($client->id, $branchId, EntrySource::Scan, $by)->forceFill(['happened_at' => $at] + $stamp)->save();
            } catch (DomainException) {
                // Sortie déjà notée ailleurs entre-temps : rien à ajouter.
            }
        }

        return ['state' => 'ok', 'line' => ''];
    }

    /**
     * @param  array{offline_id: string, synced_at: CarbonImmutable}  $stamp
     * @return array{state: string, line: string}
     */
    private function refusal(?ClientCard $client, string $code, int $branchId, CarbonImmutable $at, array $stamp, ?string $verdict, ?int $by): array
    {
        $reason = $client === null ? 'unknown' : (AccessVerdict::tryFrom((string) $verdict) ?? AccessVerdict::None)->value;
        $this->create($branchId, $client?->id, $client === null ? PassageKind::Unknown : PassageKind::Refused, $code, $reason, $at, $stamp, $by);

        return ['state' => 'ok', 'line' => ''];
    }

    /**
     * @param  array{offline_id: string, synced_at: CarbonImmutable}  $stamp
     */
    private function create(int $branchId, ?int $personId, PassageKind $kind, string $code, string $reason, CarbonImmutable $at, array $stamp, ?int $by): Passage
    {
        return Passage::query()->withoutGlobalScope('branch')->create([
            'branch_id' => $branchId,
            'person_id' => $personId,
            'kind' => $kind,
            'code' => $code === '' ? null : mb_substr($code, 0, 64),
            'reason' => $reason,
            'source' => EntrySource::Scan,
            'created_by' => $by,
            'happened_at' => $at,
        ] + $stamp);
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function t(string $key, array $replace = []): string
    {
        return Translate::text('access::access.desk.sync.'.$key, $replace);
    }
}
