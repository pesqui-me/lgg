<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Sales\Events\CashLeftOpen;
use App\Modules\Sales\Models\CashSession;
use App\Modules\Sales\Queries\CashRules;
use Carbon\CarbonImmutable;

/**
 * Le soir, à l'heure du rappel de la salle (23 h par défaut), chaque caisse encore ouverte prévient
 * le gérant, une seule fois. Une caisse ouverte la veille l'est aussi dès le lendemain. Rien ne se
 * ferme tout seul : seul un comptage ferme une caisse.
 */
final readonly class RemindOpenCashSessions
{
    public function __construct(
        private Branches $branches,
        private CashRules $rules,
        private StaffDirectory $staff,
    ) {}

    /** Nombre de caisses signalées, toutes salles. */
    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $sent = 0;
        foreach ($this->branches->activeIds() as $branchId) {
            $sent += $this->branch($branchId, $now);
        }

        return $sent;
    }

    public function branch(int $branchId, CarbonImmutable $now): int
    {
        $tz = $this->branches->timezone($branchId) ?? (string) config('app.timezone');
        $local = $now->setTimezone($tz);
        $hour = $this->rules->remindHour($branchId);
        $sessions = CashSession::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->whereNull('reminded_at')
            ->whereDoesntHave('closing')
            ->get();
        $sent = 0;
        foreach ($sessions as $session) {
            $opened = $session->created_at->setTimezone($tz);
            // L'heure du rappel du jour d'ouverture (24 : minuit, le début du lendemain).
            $due = $opened->startOfDay()->addHours($hour);
            if ($local->lessThan($due)) {
                continue;
            }
            $claimed = CashSession::query()->withoutGlobalScope('branch')->whereKey($session->id)->whereNull('reminded_at')
                ->update(['reminded_at' => $now]);
            if ($claimed !== 1) {
                continue;
            }
            CashLeftOpen::dispatch(
                $branchId,
                $this->staff->names([$session->staff_id])[$session->staff_id] ?? '',
                $opened->settings(['locale' => (string) config('app.locale')])->isoFormat('ddd D MMM, HH:mm'),
                route('drawer.index', [], false),
                $session->staff_id,
            );
            $sent++;
        }

        return $sent;
    }
}
