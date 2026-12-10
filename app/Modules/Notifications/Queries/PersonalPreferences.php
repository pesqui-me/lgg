<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Queries;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Data\PreferenceRow;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Support\I18n\Translate;
use App\Support\Notifications\Channel;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\RecipientType;
use App\Support\Notifications\Rule;

/**
 * Les règles qui peuvent prévenir une personne, avec ses choix.
 */
final readonly class PersonalPreferences
{
    public function __construct(
        private NotificationCatalog $catalog,
        private EffectiveRules $rules,
        private StaffDirectory $staff,
    ) {}

    /**
     * @return list<PreferenceRow>
     */
    public function rows(int $staffId): array
    {
        $contact = $this->staff->contact($staffId);
        $preferences = NotificationPreference::query()->where('staff_id', $staffId)->get()->keyBy('rule_code');

        $rows = [];
        foreach ($this->catalog->rules() as $default) {
            $rule = $this->rules->find($default->code, null) ?? $default;
            if (! $rule->active || ! $this->concerns($rule, $staffId)) {
                continue;
            }

            $event = $this->catalog->event($rule->eventKey);
            $preference = $preferences->get($rule->code);
            $chosen = $preference?->channels === null || $rule->mandatory
                ? $rule->channels
                : array_values(array_filter(
                    $rule->channels,
                    fn (Channel $c): bool => in_array($c->value, (array) $preference->channels, true),
                ));

            $rows[] = new PreferenceRow(
                $rule->code,
                $event === null ? $rule->code : Translate::text($event->labelKey(), [], $contact?->locale),
                $rule->channels,
                $chosen,
                ! $rule->mandatory && (bool) $preference?->is_muted,
                $rule->mandatory,
            );
        }

        return $rows;
    }

    private function concerns(Rule $rule, int $staffId): bool
    {
        foreach ($rule->recipients as $recipient) {
            $concerned = match ($recipient->type) {
                RecipientType::Subject => true,
                RecipientType::Staff => $recipient->value === (string) $staffId,
                RecipientType::Role => ($role = Role::tryFrom($recipient->value)) !== null
                    && in_array($staffId, $this->staff->activeIdsWithRole($role, null), true),
            };
            if ($concerned) {
                return true;
            }
        }

        return false;
    }
}
