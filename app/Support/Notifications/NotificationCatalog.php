<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use LogicException;

/**
 * Catalogue des événements notifiables, rempli par chaque module dans son ServiceProvider.
 * Un module coupé par la licence ne déclare rien : ses règles stockées restent inactives.
 */
final class NotificationCatalog
{
    /** @var array<string, EventDefinition> */
    private array $events = [];

    /** @var array<string, Rule> */
    private array $rules = [];

    public function declare(EventDefinition ...$definitions): void
    {
        foreach ($definitions as $definition) {
            if (isset($this->events[$definition->key])) {
                throw new LogicException("Notification event [{$definition->key}] is already declared.");
            }
            $this->events[$definition->key] = $definition;

            foreach ($definition->defaultRules as $rule) {
                if (isset($this->rules[$rule->code]) || $rule->eventKey !== $definition->key) {
                    throw new LogicException("Notification rule [{$rule->code}] is invalid or already declared.");
                }
                $this->rules[$rule->code] = $rule;
            }
        }
    }

    public function event(string $key): ?EventDefinition
    {
        return $this->events[$key] ?? null;
    }

    /**
     * @return array<string, EventDefinition>
     */
    public function events(): array
    {
        return $this->events;
    }

    public function rule(string $code): ?Rule
    {
        return $this->rules[$code] ?? null;
    }

    /**
     * @return list<Rule>
     */
    public function rules(): array
    {
        return array_values($this->rules);
    }

    /**
     * @return list<Rule>
     */
    public function rulesFor(string $eventKey): array
    {
        return array_values(array_filter($this->rules, fn (Rule $r): bool => $r->eventKey === $eventKey));
    }
}
