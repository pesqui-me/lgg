<?php

declare(strict_types=1);

namespace App\Modules\Access\Queries;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Models\Passage;
use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Qui est en salle, et les passages du jour. « En salle » se calcule (règle 7) : la dernière
 * entrée du client, ni annulée ni suivie d'une sortie, depuis moins que la durée réglée par la
 * salle. Aucune tâche ne « fait sortir » personne.
 */
final readonly class Room
{
    public function __construct(private AccessRules $rules, private Branches $branches) {}

    /**
     * Les entrées des clients en salle, la plus récente d'abord.
     *
     * @return list<Passage>
     */
    public function inside(int $branchId, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $since = $now->subMinutes($this->rules->stayMinutes($branchId));

        $latest = self::entrances($branchId)
            ->where('happened_at', '>=', $since)
            ->where('happened_at', '<=', $now)
            ->withExists(['exits as has_left' => fn (Builder $q) => $q->whereNull('cancelled_at')])
            ->orderByDesc('happened_at')->orderByDesc('id')
            ->get()
            ->unique('person_id');

        return array_values($latest->reject(fn (Passage $p): bool => (bool) $p->getAttribute('has_left'))->all());
    }

    /** L'entrée en cours de ce client dans cette salle, s'il est en salle. */
    public function entranceOf(int $personId, int $branchId, ?CarbonImmutable $now = null): ?Passage
    {
        $now ??= CarbonImmutable::now();
        $last = self::entrances($branchId)
            ->where('person_id', $personId)
            ->where('happened_at', '>=', $now->subMinutes($this->rules->stayMinutes($branchId)))
            ->where('happened_at', '<=', $now)
            ->orderByDesc('happened_at')->orderByDesc('id')
            ->first();
        if ($last === null || $last->exits()->whereNull('cancelled_at')->exists()) {
            return null;
        }

        return $last;
    }

    /**
     * Les compteurs du jour (dans le fuseau de la salle) : entrées, sorties, refus, cartes inconnues.
     * Une entrée annulée ne compte pas.
     *
     * @return array{in: int, out: int, refused: int, unknown: int}
     */
    public function counts(int $branchId, ?CarbonImmutable $day = null): array
    {
        [$from, $to] = $this->day($branchId, $day);
        $rows = Passage::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->whereNull('cancelled_at')
            ->whereBetween('happened_at', [$from, $to])
            ->selectRaw('kind, count(*) as n')
            ->groupBy('kind')
            ->pluck('n', 'kind');

        return [
            'in' => (int) ($rows[PassageKind::In->value] ?? 0),
            'out' => (int) ($rows[PassageKind::Out->value] ?? 0),
            'refused' => (int) ($rows[PassageKind::Refused->value] ?? 0),
            'unknown' => (int) ($rows[PassageKind::Unknown->value] ?? 0),
        ];
    }

    /**
     * Les passages du jour, le plus récent d'abord, annulés compris (barrés à l'écran).
     *
     * @param  list<PassageKind>  $kinds  vide = tous
     * @return list<Passage>
     */
    public function journal(int $branchId, ?CarbonImmutable $day = null, array $kinds = [], int $limit = 300): array
    {
        [$from, $to] = $this->day($branchId, $day);

        return array_values(Passage::query()->withoutGlobalScope('branch')
            ->with(['entrance', 'lentFrom', 'point'])
            ->where('branch_id', $branchId)
            ->whereBetween('happened_at', [$from, $to])
            ->when($kinds !== [], fn (Builder $q) => $q->whereIn('kind', array_map(fn (PassageKind $k): string => $k->value, $kinds)))
            ->orderByDesc('happened_at')->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->all());
    }

    /** Le dernier passage noté dans la salle (entrée, sortie ou refus), annulés exceptés. */
    public function last(int $branchId): ?Passage
    {
        return Passage::query()->withoutGlobalScope('branch')
            ->with(['entrance', 'lentFrom', 'point'])
            ->where('branch_id', $branchId)
            ->whereNull('cancelled_at')
            ->orderByDesc('happened_at')->orderByDesc('id')
            ->first();
    }

    public function timezone(int $branchId): string
    {
        return $this->branches->timezone($branchId) ?? (string) config('app.timezone');
    }

    /**
     * Le début et la fin du jour dans le fuseau de la salle, en UTC.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function day(int $branchId, ?CarbonImmutable $day = null): array
    {
        $local = ($day ?? CarbonImmutable::now())->setTimezone($this->timezone($branchId));

        return [$local->startOfDay()->utc(), $local->endOfDay()->utc()];
    }

    /**
     * @return Builder<Passage>
     */
    private static function entrances(int $branchId): Builder
    {
        return Passage::query()->withoutGlobalScope('branch')
            ->with(['lentFrom', 'point'])
            ->where('branch_id', $branchId)
            ->where('kind', PassageKind::In->value)
            ->whereNull('cancelled_at')
            ->whereNotNull('person_id');
    }
}
