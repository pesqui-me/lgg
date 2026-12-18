<?php

declare(strict_types=1);

namespace App\Modules\Access\Queries;

use App\Modules\Access\Models\Guest;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Access\GuestRule;
use App\Support\Access\GuestVisits;
use Carbon\CarbonImmutable;

/**
 * Les invités : combien un membre en a fait entrer ce mois-ci (toutes salles, mois de la salle
 * où il se trouve), et les invités récents d'une salle, à relancer.
 */
final readonly class Guests implements GuestVisits
{
    public function __construct(private Branches $branches) {}

    public function rule(int $memberId, int $branchId, int $allowed): GuestRule
    {
        $from = CarbonImmutable::now($this->timezone($branchId))->startOfMonth()->utc();
        $used = Guest::query()->withoutGlobalScope('branch')
            ->where('member_id', $memberId)
            ->whereNull('cancelled_at')
            ->where('happened_at', '>=', $from)
            ->orderByDesc('happened_at')
            ->get(['happened_at']);
        $last = $used->first()?->happened_at;

        return new GuestRule($allowed, $used->count(), $last?->setTimezone($this->timezone($branchId)));
    }

    public function recent(int $branchId, int $days = 30): array
    {
        $rows = Guest::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->whereNull('cancelled_at')
            ->where('happened_at', '>=', CarbonImmutable::now()->subDays($days))
            ->orderByDesc('happened_at')
            ->get();
        $seen = [];
        $recent = [];
        foreach ($rows as $row) {
            if (isset($seen[$row->guest_id])) {
                continue;
            }
            $seen[$row->guest_id] = true;
            $recent[] = ['guest' => $row->guest_id, 'member' => $row->member_id, 'at' => $row->happened_at];
        }

        return $recent;
    }

    private function timezone(int $branchId): string
    {
        return $this->branches->timezone($branchId) ?? (string) config('app.timezone');
    }
}
