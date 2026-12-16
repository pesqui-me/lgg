<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Sales\Events\TabReminded;
use App\Modules\Sales\Jobs\SendTabMail;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Queries\TabRules;
use App\Modules\Sales\Queries\Tabs;
use Carbon\CarbonImmutable;

/**
 * Passage des rappels d'ardoise (tâche planifiée, toutes les 15 minutes) : entre 8 h et 20 h,
 * heure de chaque salle, le client dont l'ardoise est ouverte depuis le délai de la salle (7 jours
 * par défaut) reçoit un e-mail avec ce qu'il doit et le lien de son ardoise ; puis un autre à
 * chaque nouveau délai, tant qu'elle n'est pas réglée. Sans adresse e-mail, l'accueil le voit sur
 * la fiche du client.
 */
final readonly class SendTabReminders
{
    public const int FROM_HOUR = 8;

    public const int UNTIL_HOUR = 20;

    public function __construct(
        private Branches $branches,
        private Tabs $tabs,
        private TabRules $rules,
        private Clients $clients,
    ) {}

    /** Nombre de rappels partis, toutes salles. */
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
        $local = $now->setTimezone($this->branches->timezone($branchId) ?? (string) config('app.timezone'));
        if ($local->hour < self::FROM_HOUR || $local->hour >= self::UNTIL_HOUR) {
            return 0;
        }
        $cutoff = $now->subDays($this->rules->remindDays($branchId));
        $sent = 0;
        foreach ($this->tabs->board($branchId) as $tab) {
            if ($tab->created_at->greaterThan($cutoff) || ($tab->reminded_at !== null && $tab->reminded_at->greaterThan($cutoff))) {
                continue;
            }
            $client = $this->clients->findById($tab->person_id);
            if ($client === null || ! SendTabMail::reachable($client->email)) {
                continue;
            }
            // Un seul passage prend le rappel, même si deux tournent en même temps.
            $claimed = SaleTab::query()->withoutGlobalScope('branch')->whereKey($tab->id)
                ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<=', $cutoff))
                ->update(['reminded_at' => $now]);
            if ($claimed === 1) {
                SendTabMail::dispatch($tab->id, SendTabMail::REMINDER);
                $due = $tab->due();
                TabReminded::dispatch(
                    $branchId,
                    $client->name,
                    $due->format((string) config('app.locale')),
                    $due->amountMinor,
                    (int) $tab->created_at->diffInDays($now, true),
                    route('tabs.index', ['ardoise' => $tab->public_id], false),
                    null,
                );
                $sent++;
            }
        }

        return $sent;
    }
}
