<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Enums\DeliveryStatus;
use App\Modules\Notifications\Jobs\SendDelivery;
use App\Modules\Notifications\Models\NotificationDelivery;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Notifications\Queries\EffectiveRules;
use App\Modules\Notifications\Queries\QuietHours;
use App\Support\Notifications\Channel;
use App\Support\Notifications\Importance;
use App\Support\Notifications\NotifiableEvent;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\RecipientType;
use App\Support\Notifications\Rule;
use App\Support\Notifications\Timing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Applique les règles d'un événement : qui prévenir, sur quel canal, quand.
 * Un gérant ne reçoit jamais rien d'une succursale qu'il ne voit pas.
 */
final readonly class Notify
{
    public function __construct(
        private NotificationCatalog $catalog,
        private EffectiveRules $rules,
        private StaffDirectory $staff,
        private QuietHours $quietHours,
    ) {}

    /**
     * @return list<StaffNotification>
     */
    public function handle(NotifiableEvent $event): array
    {
        if ($this->catalog->event($event->notificationKey()) === null) {
            return [];
        }

        $created = [];
        foreach ($this->rules->forEvent($event->notificationKey(), $event->notificationBranchId()) as $rule) {
            array_push($created, ...$this->applyRule($rule, $event));
        }

        return $created;
    }

    /**
     * Applique une seule règle (utilisé aussi par l'escalade).
     *
     * @return list<StaffNotification>
     */
    public function applyRule(Rule $rule, NotifiableEvent $event): array
    {
        if (! $rule->active || ($rule->condition !== null && ! $rule->condition->passes($event->notificationData()))) {
            return [];
        }

        $created = [];
        foreach ($this->recipients($rule, $event) as $staffId) {
            $notification = $this->deliver($rule, $event, $staffId);
            if ($notification !== null) {
                $created[] = $notification;
            }
        }

        return $created;
    }

    /**
     * @return list<int>
     */
    private function recipients(Rule $rule, NotifiableEvent $event): array
    {
        $branchId = $event->notificationBranchId();
        $subject = $event->notificationSubjectStaffId();
        $ids = [];

        foreach ($rule->recipients as $recipient) {
            $found = match ($recipient->type) {
                RecipientType::Role => ($role = Role::tryFrom($recipient->value)) === null
                    ? []
                    : $this->staff->activeIdsWithRole($role, $rule->allBranches ? null : $branchId),
                RecipientType::Staff => ctype_digit($recipient->value) ? [(int) $recipient->value] : [],
                RecipientType::Subject => $subject === null ? [] : [$subject],
            };

            foreach ($found as $id) {
                // La personne concernée est toujours prévenue ; les autres seulement si elles
                // voient la succursale de l'événement.
                $isSubject = $recipient->type === RecipientType::Subject;
                if ($isSubject || $rule->allBranches || $this->staff->canSeeBranch($id, $branchId)) {
                    $ids[$id] = $id;
                }
            }
        }

        return array_values($ids);
    }

    private function deliver(Rule $rule, NotifiableEvent $event, int $staffId): ?StaffNotification
    {
        $preference = NotificationPreference::query()
            ->where('staff_id', $staffId)
            ->where('rule_code', $rule->code)
            ->first();

        if ($preference !== null && $preference->is_muted && ! $rule->mandatory) {
            return null;
        }

        $channels = $this->channels($rule, $preference);
        if ($channels === []) {
            return null;
        }

        return DB::transaction(function () use ($rule, $event, $staffId, $channels): StaffNotification {
            $grouped = $rule->timing === Timing::Grouped && $this->sentRecently($rule, $staffId);

            $notification = StaffNotification::query()->create([
                'staff_id' => $staffId,
                'rule_code' => $rule->code,
                'event_key' => $event->notificationKey(),
                'branch_id' => $event->notificationBranchId(),
                'importance' => $rule->importance,
                'data' => $event->notificationData(),
                'is_in_app' => in_array(Channel::InApp, $channels, true),
                'action_key' => $event->notificationActionKey(),
            ]);

            foreach ($channels as $channel) {
                if ($channel === Channel::InApp) {
                    continue;
                }

                $status = match (true) {
                    $rule->timing === Timing::DailyDigest => DeliveryStatus::Digest,
                    $grouped => DeliveryStatus::Grouped,
                    default => DeliveryStatus::Queued,
                };

                // Heures calmes : un message non urgent attend la fin de la plage de la personne.
                $availableAt = $status === DeliveryStatus::Queued && $rule->importance !== Importance::Urgent
                    ? $this->quietHours->endsAt($staffId, $event->notificationBranchId())
                    : null;

                $delivery = NotificationDelivery::query()->create([
                    'staff_notification_id' => $notification->id,
                    'channel' => $channel,
                    'status' => $status,
                    'available_at' => $availableAt,
                ]);

                if ($status === DeliveryStatus::Queued) {
                    SendDelivery::dispatch($delivery->id)->delay($availableAt)->afterCommit();
                }
            }

            return $notification;
        });
    }

    /**
     * Canaux de la règle, réduits au choix de la personne (sauf règle obligatoire).
     *
     * @return list<Channel>
     */
    private function channels(Rule $rule, ?NotificationPreference $preference): array
    {
        if ($rule->mandatory || $preference?->channels === null) {
            return $rule->channels;
        }

        $chosen = array_filter(array_map(Channel::tryFrom(...), $preference->channels));

        return array_values(array_filter($rule->channels, fn (Channel $c): bool => in_array($c, $chosen, true)));
    }

    private function sentRecently(Rule $rule, int $staffId): bool
    {
        $minutes = $rule->groupMinutes ?? 30;

        return StaffNotification::query()
            ->where('staff_id', $staffId)
            ->where('rule_code', $rule->code)
            ->where('created_at', '>=', CarbonImmutable::now()->subMinutes($minutes))
            ->exists();
    }
}
