<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Entitlements\Data\DueReminder;
use App\Modules\Entitlements\Enums\ReminderKind;
use App\Modules\Entitlements\Enums\ReminderStatus;
use App\Modules\Entitlements\Events\RemindersReached;
use App\Modules\Entitlements\Jobs\SendMemberReminder;
use App\Modules\Entitlements\Models\EntitlementReminder;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Entitlements\Queries\DueReminders;
use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Passage des rappels automatiques (tâche planifiée, toutes les 15 minutes) : entre 8 h et 20 h,
 * heure de chaque succursale, les clients qui atteignent un moment de relance reçoivent un e-mail
 * (un seul par jour et par client : le plus pressant ; l'autre part le lendemain). Sans adresse
 * e-mail, l'accueil le voit dans Relances et prévient le client sur WhatsApp. L'équipe reçoit,
 * par moment, la liste des clients concernés.
 */
final readonly class SendDueReminders
{
    public const int FROM_HOUR = 8;

    public const int UNTIL_HOUR = 20;

    /** Noms cités dans la notification de l'équipe. */
    private const int NAMES = 4;

    public function __construct(
        private Branches $branches,
        private DueReminders $due,
        private BranchRules $rules,
        private Clients $clients,
    ) {}

    /** Nombre de moments traités, toutes succursales. */
    public function handle(): int
    {
        $total = 0;
        foreach ($this->branches->activeIds() as $branchId) {
            $total += $this->branch($branchId);
        }

        return $total;
    }

    public function branch(int $branchId): int
    {
        $local = CarbonImmutable::now($this->branches->timezone($branchId) ?? (string) config('app.timezone'));
        if ($local->hour < self::FROM_HOUR || $local->hour >= self::UNTIL_HOUR) {
            return 0;
        }
        $due = $this->due->for($branchId);
        if ($due === []) {
            return 0;
        }

        $cards = $this->clients->findMany(array_values(array_unique(array_map(fn (DueReminder $d): int => $d->personId, $due))));
        $messaged = $this->messagedToday(array_keys($cards), $local);
        $reached = [];
        foreach ($due as $reminder) {
            $card = $cards[$reminder->personId] ?? null;
            if ($card === null) {
                continue;
            }
            $status = match (true) {
                ! $this->rules->reminds($reminder->kind, $branchId) => ReminderStatus::Off,
                ! SendMemberReminder::reachable($card->email) => ReminderStatus::NoEmail,
                default => ReminderStatus::Queued,
            };
            // Un seul e-mail par jour : l'autre moment attend demain (chacun a quelques jours de marge).
            if ($status === ReminderStatus::Queued && isset($messaged[$reminder->personId])) {
                continue;
            }

            try {
                $row = EntitlementReminder::query()->create([
                    'entitlement_id' => $reminder->entitlementId,
                    'person_id' => $reminder->personId,
                    'branch_id' => $branchId,
                    'kind' => $reminder->kind,
                    'due_on' => $reminder->dueOn->toDateString(),
                    'status' => $status,
                ]);
            } catch (UniqueConstraintViolationException) {
                continue; // un autre passage l'a déjà pris
            }
            if ($status === ReminderStatus::Queued) {
                $messaged[$reminder->personId] = true;
                SendMemberReminder::dispatch($row->id);
            }
            $reached[$reminder->kind->value][] = $card;
        }

        foreach ($reached as $kind => $list) {
            $this->tellTeam(ReminderKind::from($kind), $branchId, $list);
        }

        return array_sum(array_map(count(...), $reached));
    }

    /**
     * Clients qui ont déjà reçu (ou vont recevoir) un rappel aujourd'hui, heure de la succursale.
     *
     * @param  list<int>  $personIds
     * @return array<int, true>
     */
    private function messagedToday(array $personIds, CarbonImmutable $local): array
    {
        $done = [];
        EntitlementReminder::query()->withoutGlobalScope('branch')
            ->whereIn('person_id', $personIds)
            ->whereIn('status', [ReminderStatus::Queued->value, ReminderStatus::Sent->value])
            ->where('created_at', '>=', $local->startOfDay()->utc())
            ->pluck('person_id')
            ->each(function (mixed $id) use (&$done): void {
                $done[(int) $id] = true;
            });

        return $done;
    }

    /**
     * @param  list<ClientCard>  $cards
     */
    private function tellTeam(ReminderKind $kind, int $branchId, array $cards): void
    {
        $names = array_map(fn (ClientCard $c): string => $c->name, array_slice($cards, 0, self::NAMES));
        $more = count($cards) - count($names);
        $params = $kind->tab() === 'fin' ? [] : ['liste' => $kind->tab()];

        RemindersReached::dispatch(
            $kind,
            $branchId,
            count($cards),
            implode(', ', $names).($more > 0 ? ' +'.$more : ''),
            route('entitlements.renewals', $params, false),
        );
    }
}
