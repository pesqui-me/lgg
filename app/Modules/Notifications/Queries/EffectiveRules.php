<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Queries;

use App\Modules\Notifications\Models\NotificationRule;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Rule;

/**
 * Règle appliquée = défaut du module, puis surcharge de l'organisation, puis surcharge de la
 * succursale de l'événement.
 */
final readonly class EffectiveRules
{
    public function __construct(private NotificationCatalog $catalog) {}

    /**
     * @return list<Rule>
     */
    public function forEvent(string $eventKey, ?int $branchId): array
    {
        $rules = [];
        foreach ($this->catalog->rulesFor($eventKey) as $default) {
            $rules[] = $this->resolve($default, $branchId);
        }

        return $rules;
    }

    public function find(string $code, ?int $branchId): ?Rule
    {
        $default = $this->catalog->rule($code);

        return $default === null ? null : $this->resolve($default, $branchId);
    }

    private function resolve(Rule $default, ?int $branchId): Rule
    {
        $overrides = NotificationRule::query()
            ->where('code', $default->code)
            ->where(fn ($q) => $q->whereNull('branch_id')->when(
                $branchId !== null,
                fn ($w) => $w->orWhere('branch_id', $branchId),
            ))
            ->get()
            ->sortBy(fn (NotificationRule $r): int => $r->branch_id === null ? 0 : 1);

        $rule = $default;
        foreach ($overrides as $override) {
            $rule = $rule->with($override->data);
        }

        return $rule;
    }
}
