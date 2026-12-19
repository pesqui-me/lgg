<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire;

use App\Modules\Access\Actions\AdmitGuest;
use App\Modules\Access\Actions\CancelExit;
use App\Modules\Access\Actions\RecordExit;
use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Access\Queries\Affluence;
use App\Modules\Access\Queries\LetIns;
use App\Modules\Access\Queries\Room;
use App\Modules\Access\Queries\Team;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientSegments;
use App\Support\Clients\EntrySource;
use App\Support\I18n\Translate;
use App\Support\Ui\Initials;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Accès › En salle : qui est dans la salle en ce moment (avec « Sortie »), les compteurs du jour et
 * le journal des passages, refus et cartes inconnues compris. La page se met à jour seule.
 */
#[Layout('layouts::admin')]
final class RoomPage extends Component
{
    public const array TABS = ['room', 'log', 'team'];

    public const array FILTERS = ['all', 'in', 'out', 'refused', 'let_in', 'lent', 'offline'];

    #[Url(except: 'room')]
    public string $tab = 'room';

    #[Url(except: 'all')]
    public string $filter = 'all';

    public string $search = '';

    /** La salle affichée : celle du poste, ou celle choisie en vue consolidée (direction). */
    #[Locked]
    public ?int $branch = null;

    public string $notice = '';

    public string $error = '';

    public function mount(BranchContext $context, Branches $branches): void
    {
        abort_unless(Gate::allows('access.view'), 403);
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'room';
        }
        if (! in_array($this->filter, self::FILTERS, true)) {
            $this->filter = 'all';
        }
        $this->branch = $context->id() ?? ($branches->activeIds()[0] ?? null);
    }

    public function show(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'room';
    }

    public function narrow(string $filter): void
    {
        $this->filter = in_array($filter, self::FILTERS, true) ? $filter : 'all';
        $this->tab = 'log';
    }

    public function showBranch(int $branchId, BranchContext $context, Branches $branches): void
    {
        if ($context->id() === null && in_array($branchId, $branches->activeIds(), true)) {
            $this->branch = $branchId;
            $this->reset('notice', 'error');
        }
    }

    /** « Sortie » sur une ligne de la liste : le client quitte la salle maintenant. */
    public function leave(string $passageId, RecordExit $exit, Clients $clients): void
    {
        abort_unless(Gate::allows('access.view') && Gate::allows('entitlements.enter'), 403);
        $entrance = $this->passage($passageId, PassageKind::In);
        $this->reset('notice', 'error');
        try {
            $exit->handle((int) $entrance->person_id, $entrance->branch_id, EntrySource::Desk, self::actor());
        } catch (AccessRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $name = $clients->findById((int) $entrance->person_id)->name ?? '';
        $this->notice = Translate::text('access::access.room.left', ['name' => $name]);
    }

    /** Une sortie notée par erreur : le client revient dans la liste. */
    public function undoExit(string $passageId, CancelExit $cancel, Clients $clients): void
    {
        abort_unless(Gate::allows('access.view') && Gate::allows('entitlements.enter'), 403);
        $exit = $this->passage($passageId, PassageKind::Out);
        $this->reset('notice', 'error');
        try {
            $cancel->handle($exit, self::actor());
        } catch (AccessRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $name = $clients->findById((int) $exit->person_id)->name ?? '';
        $this->notice = Translate::text('access::access.room.exit_cancelled', ['name' => $name]);
    }

    /** Une entrée ou une sortie au scan, ailleurs sur l'écran : la liste se redessine. */
    #[On('entry-changed')]
    public function refreshRoom(): void {}

    public function render(Room $room, AccessRules $rules, Affluence $affluence, Team $team, LetIns $letIns, Clients $clients, Branches $branches, BranchContext $context): View
    {
        // Dans une salle, on ne voit que sa salle, quoi que dise la page.
        $branchId = $context->id() ?? $this->branch;
        $data = ['branchId' => $branchId, 'branches' => [], 'inside' => [], 'log' => [], 'counts' => null, 'last' => null, 'stay' => AccessRules::DEFAULT_STAY, 'exitOnRescan' => true, 'pending' => 0, 'affluence' => null, 'capacity' => 0, 'absent' => null, 'team' => []];
        if ($context->id() === null) {
            $data['branches'] = $branches->names($branches->activeIds());
        }

        if ($branchId !== null) {
            $now = CarbonImmutable::now();
            $timezone = $room->timezone($branchId);
            $inside = $room->inside($branchId, $now);
            // « À régulariser » : les clients laissés entrer, sur 31 jours, toujours sans droit valable.
            $pending = $letIns->pending($branchId, $now);
            $log = $this->filter === 'let_in' ? $pending : $room->journal($branchId, $now, match ($this->filter) {
                'in', 'lent' => [PassageKind::In],
                'out' => [PassageKind::Out],
                'refused' => [PassageKind::Refused, PassageKind::Unknown],
                default => [],
            });
            if ($this->filter === 'lent') {
                $log = array_values(array_filter($log, fn (Passage $p): bool => $p->lent_from_id !== null));
            }
            if ($this->filter === 'offline') {
                $log = array_values(array_filter($log, fn (Passage $p): bool => $p->offline_id !== null));
            }
            $data['pending'] = count($pending);
            $last = $room->last($branchId);
            $ids = array_values(array_unique(array_filter(array_map(
                fn (Passage $p): ?int => $p->person_id,
                [...$inside, ...$log, ...($last === null ? [] : [$last])],
            ))));
            $cards = $clients->findMany($ids);
            $term = mb_strtolower(trim($this->search));

            $data['inside'] = array_values(array_filter(
                array_map(fn (Passage $p): array => $this->line($p, $cards, $timezone, $now), $inside),
                fn (array $line): bool => $term === '' || str_contains(mb_strtolower($line['name'].' '.$line['code']), $term),
            ));
            $data['log'] = array_values(array_filter(
                array_map(fn (Passage $p): array => $this->line($p, $cards, $timezone, $now), $log),
                fn (array $line): bool => $term === '' || str_contains(mb_strtolower($line['name'].' '.$line['code']), $term),
            ));
            $data['counts'] = $room->counts($branchId, $now) + ['inside' => count($inside)];
            $data['last'] = $last === null ? null : $this->line($last, $cards, $timezone, $now);
            $data['stay'] = $rules->stayMinutes($branchId);
            $data['exitOnRescan'] = $rules->exitOnRescan($branchId);
            $data['affluence'] = $affluence->day($branchId, $now);
            if ($this->tab === 'team') {
                $data['team'] = $this->teamLines($team->today($branchId, $now), $timezone);
            }
            $data['capacity'] = $rules->capacity($branchId);
            // Abonnés sans venue depuis 10 jours : on les appelle depuis Relances.
            if (Gate::allows('entitlements.follow_up') && app()->bound(ClientSegments::class) && Route::has('entitlements.renewals')) {
                $data['absent'] = count(app(ClientSegments::class)->absent($branchId));
            }
        }

        return view('access::livewire.room', $data + [
            'canExit' => Gate::allows('entitlements.enter'),
            'canConfigure' => Gate::allows('access.configure'),
        ])->title(Translate::text('access::access.room.title'));
    }

    /**
     * Une ligne lisible : nom, code, heure, durée, verdict et détail.
     *
     * @param  array<int, ClientCard>  $cards
     * @return array{id: string, kind: string, day: string, name: string, code: string, initials: string, photo: string|null, time: string, duration: string, detail: string, source: string, cancelled: bool, off_hours: bool, lent: bool, offline: bool, check: bool, url: string|null}
     */
    private function line(Passage $p, array $cards, string $timezone, CarbonImmutable $now): array
    {
        $card = $p->person_id === null ? null : ($cards[$p->person_id] ?? null);
        $t = fn (string $key, array $replace = []): string => Translate::text('access::access.'.$key, $replace);
        $name = $card === null ? ($p->person_id === null ? $t('log.unknown_card') : $t('log.removed_client')) : $card->name;
        $since = $p->kind === PassageKind::Out && $p->entrance !== null ? $p->entrance->happened_at : $p->happened_at;
        $until = $p->kind === PassageKind::Out ? $p->happened_at : $now;
        $letIn = $p->isLetIn();
        $detail = match ($p->kind) {
            PassageKind::In => match (true) {
                $p->isCancelled() => $t('log.in_cancelled'),
                $p->reason === AdmitGuest::REASON => $t('log.guest'),
                $p->reason === Passage::OFFLINE_CHECK => $t('log.offline_check', ['why' => (string) $p->note]),
                $letIn => $t('log.let_in_detail', ['why' => $t('reasons.'.($p->verdict ?? 'none')), 'motive' => $p->note ?? $t('let_in.motives.'.($p->motive->value ?? 'other'))]),
                $p->lentFrom !== null => $t('log.lent_detail', [
                    'branch' => $this->branchName($p->lentFrom->branch_id),
                    'time' => $p->lentFrom->happened_at->setTimezone($timezone)->format('H:i'),
                    'minutes' => max(1, (int) $p->lentFrom->happened_at->diffInMinutes($p->happened_at)),
                ]),
                default => '',
            },
            PassageKind::Out => $t('log.stayed', ['duration' => self::duration($since, $until)]),
            PassageKind::Refused => $t('reasons.'.($p->reason ?? 'none')),
            PassageKind::Unknown => $t('log.unknown_code', ['code' => (string) $p->code]),
        };

        return [
            'id' => $p->public_id,
            'kind' => $letIn ? 'let_in' : $p->kind->value,
            'day' => $p->happened_at->setTimezone($timezone)->settings(['locale' => app()->getLocale()])->isoFormat('D MMMM'),
            'name' => $name,
            'code' => $card === null ? (string) $p->code : $card->code,
            'initials' => $card === null ? '?' : Initials::of($card->name),
            'photo' => $card?->photoUrl,
            'time' => $p->happened_at->setTimezone($timezone)->format('H:i'),
            'duration' => self::duration($p->happened_at, $now),
            'detail' => $detail,
            'source' => $p->point !== null ? $p->point->name : $t('sources.'.$p->source->value),
            'cancelled' => $p->isCancelled(),
            'off_hours' => $p->off_hours,
            'lent' => $p->lent_from_id !== null,
            'offline' => $p->offline_id !== null,
            'check' => $p->reason === Passage::OFFLINE_CHECK,
            'url' => $card !== null && Route::has('clients.show') ? route('clients.show', $card->publicId) : null,
        ];
    }

    /**
     * L'équipe du jour, prête à afficher : arrivée, départ ou « encore là », temps de présence.
     *
     * @param  list<array{staff: int, first: CarbonImmutable, last: CarbonImmutable|null, here: bool, minutes: int}>  $team
     * @return list<array{id: int, name: string, initials: string, line: string, here: bool}>
     */
    private function teamLines(array $team, string $timezone): array
    {
        $names = app(StaffDirectory::class)->names(array_map(fn (array $m): int => $m['staff'], $team));
        $t = fn (string $key, array $replace = []): string => Translate::text('access::access.team.'.$key, $replace);

        return array_map(function (array $m) use ($names, $timezone, $t): array {
            $name = $names[$m['staff']] ?? '';
            $from = $m['first']->setTimezone($timezone)->format('H:i');
            $present = self::duration($m['first'], $m['first']->addMinutes($m['minutes']));

            return [
                'id' => $m['staff'],
                'name' => $name,
                'initials' => Initials::of($name),
                'line' => $m['last'] === null
                    ? $t('since', ['time' => $from, 'duration' => $present])
                    : $t('left', ['from' => $from, 'to' => $m['last']->setTimezone($timezone)->format('H:i'), 'duration' => $present]),
                'here' => $m['here'],
            ];
        }, $team);
    }

    private function branchName(int $branchId): string
    {
        return app(Branches::class)->names([$branchId])[$branchId] ?? '';
    }

    private static function duration(CarbonImmutable $from, CarbonImmutable $to): string
    {
        $minutes = max(0, intdiv($to->getTimestamp() - $from->getTimestamp(), 60));
        if ($minutes < 60) {
            return Translate::text('access::access.duration.minutes', ['m' => $minutes]);
        }

        return Translate::text('access::access.duration.hours', ['h' => intdiv($minutes, 60), 'm' => str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT)]);
    }

    private function passage(string $publicId, PassageKind $kind): Passage
    {
        $passage = Passage::query()->withoutGlobalScope('branch')
            ->where('public_id', $publicId)
            ->where('kind', $kind->value)
            ->where('branch_id', app(BranchContext::class)->id() ?? $this->branch)
            ->first();
        abort_if($passage === null, 404);

        return $passage;
    }

    private static function actor(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
