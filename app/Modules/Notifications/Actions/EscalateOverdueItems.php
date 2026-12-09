<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Notifications\Data\StoredEvent;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Notifications\Queries\EffectiveRules;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use Carbon\CarbonImmutable;

/**
 * Un élément « à traiter » resté sans suite plus longtemps que prévu par sa règle est
 * transmis au rôle d'escalade (ex. gérant → propriétaire). Une seule fois par élément.
 */
final readonly class EscalateOverdueItems
{
    public const string SUFFIX = '.escalation';

    public function __construct(
        private EffectiveRules $rules,
        private Notify $notify,
    ) {}

    /**
     * @return int nombre d'éléments transmis
     */
    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        $pending = StaffNotification::query()
            ->whereNotNull('action_key')
            ->whereNull('resolved_at')
            ->whereNull('escalated_at')
            ->where('rule_code', 'not like', '%'.self::SUFFIX)
            ->orderBy('id')
            ->get()
            ->unique(fn (StaffNotification $n): string => $n->action_key.'|'.$n->rule_code);

        $escalated = 0;
        foreach ($pending as $notification) {
            $rule = $this->rules->find($notification->rule_code, $notification->branch_id);
            if ($rule === null || $rule->escalateAfterHours === null || $rule->escalateToRole === null) {
                continue;
            }
            if ($notification->created_at->addHours($rule->escalateAfterHours)->greaterThan($now)) {
                continue;
            }

            $this->notify->applyRule(new Rule(
                code: $rule->code.self::SUFFIX,
                eventKey: $rule->eventKey,
                recipients: [Recipient::role($rule->escalateToRole)],
                channels: $rule->channels,
                importance: $rule->importance,
            ), new StoredEvent($notification));

            StaffNotification::query()
                ->where('action_key', $notification->action_key)
                ->where('rule_code', $notification->rule_code)
                ->update(['escalated_at' => $now]);
            $escalated++;
        }

        return $escalated;
    }
}
