<?php

declare(strict_types=1);

namespace App\Modules\Access\Queries;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Models\Passage;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Support\Access\LetInRule;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les clients laissés entrer sans droit : combien de fois ce mois-ci (pour savoir si le code du
 * gérant est demandé) et lesquels restent « à régulariser » (toujours sans droit valable).
 * Tout se calcule : rien n'est stocké (règle 7).
 */
final readonly class LetIns
{
    /** Un client laissé entrer reste « à régulariser » pendant ce nombre de jours au plus. */
    public const int PENDING_DAYS = 31;

    public function __construct(private AccessRules $rules, private Room $room, private StaffApprovals $approvals) {}

    public function rule(int $personId, int $branchId, string $verdict, ?int $by = null): ?LetInRule
    {
        if (! $this->rules->letIn($branchId) || ! in_array($verdict, AccessRules::LET_IN_VERDICTS, true)) {
            return null;
        }
        [$from, $to] = $this->month($branchId);
        $month = self::letIns($branchId)->where('person_id', $personId)->whereBetween('happened_at', [$from, $to]);
        $used = (clone $month)->count();
        $last = $month->orderByDesc('happened_at')->first();
        $free = $this->rules->letInFree($branchId);
        $blocked = $verdict === AccessVerdict::Blocked->value;
        $manager = $by !== null && $this->approvals->allows($by, $branchId, 'access.let_in');

        return new LetInRule(! $manager && ($blocked || $used >= $free), $used, $free, $last?->happened_at, $blocked);
    }

    /**
     * Les clients laissés entrer ces 31 derniers jours qui n'ont toujours pas de droit valable ici,
     * le dernier passage de chacun, le plus récent d'abord.
     *
     * @return list<Passage>
     */
    public function pending(int $branchId, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $latest = self::letIns($branchId)
            ->where('happened_at', '>=', $now->subDays(self::PENDING_DAYS))
            ->orderByDesc('happened_at')->orderByDesc('id')
            ->get()
            ->unique('person_id')
            ->values();
        if ($latest->isEmpty() || ! app()->bound(ClientAccess::class)) {
            return [];
        }
        $checks = app(ClientAccess::class)->for(array_values(array_map('intval', $latest->pluck('person_id')->all())), $branchId);

        return array_values($latest->filter(fn (Passage $p): bool => ! ($checks[(int) $p->person_id] ?? null)?->verdict->allowed())->all());
    }

    /**
     * Le début et la fin du mois en cours dans le fuseau de la salle, en UTC.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function month(int $branchId, ?CarbonImmutable $now = null): array
    {
        $local = ($now ?? CarbonImmutable::now())->setTimezone($this->room->timezone($branchId));

        return [$local->startOfMonth()->utc(), $local->endOfMonth()->utc()];
    }

    /**
     * @return Builder<Passage>
     */
    private static function letIns(int $branchId): Builder
    {
        return Passage::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->where('kind', PassageKind::In->value)
            ->where('reason', Passage::LET_IN)
            ->whereNull('cancelled_at')
            ->whereNotNull('person_id');
    }
}
