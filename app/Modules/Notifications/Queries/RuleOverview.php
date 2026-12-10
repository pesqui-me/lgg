<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Queries;

use App\Modules\Notifications\Data\RuleRow;
use App\Modules\Notifications\Models\NotificationRule;
use App\Support\I18n\Translate;
use App\Support\Notifications\NotificationCatalog;

/**
 * Toutes les règles, telles qu'elles s'appliquent à l'organisation ($branchId null) ou à une
 * succursale, regroupées par module.
 */
final readonly class RuleOverview
{
    public function __construct(
        private NotificationCatalog $catalog,
        private EffectiveRules $rules,
    ) {}

    /**
     * @return array<string, list<RuleRow>>
     */
    public function byModule(?int $branchId): array
    {
        $overridden = NotificationRule::query()->where('branch_id', $branchId)->pluck('code')->all();

        $groups = [];
        foreach ($this->catalog->events() as $event) {
            foreach ($this->catalog->rulesFor($event->key) as $default) {
                $groups[$event->translationNamespace][] = new RuleRow(
                    Translate::text($event->labelKey()),
                    $this->rules->find($default->code, $branchId) ?? $default,
                    in_array($default->code, $overridden, true),
                );
            }
        }

        return $groups;
    }
}
