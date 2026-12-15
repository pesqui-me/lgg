<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Queries;

use App\Modules\Notifications\Actions\UpdateRule;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\RecipientType;
use App\Support\Notifications\Rule;
use App\Support\Notifications\RuleSwitches;

final readonly class BranchRuleSwitches implements RuleSwitches
{
    public function __construct(
        private EffectiveRules $rules,
        private UpdateRule $update,
    ) {}

    public function roles(string $code, int $branchId): array
    {
        $rule = $this->rules->find($code, $branchId);

        return $rule === null || ! $rule->active ? [] : self::roleValues($rule);
    }

    public function set(string $code, int $branchId, string $role, bool $on, ?int $by = null): void
    {
        $rule = $this->rules->find($code, $branchId);
        if ($rule === null || in_array($role, $this->roles($code, $branchId), true) === $on) {
            return;
        }

        $others = array_values(array_filter(
            $rule->recipients,
            fn (Recipient $r): bool => ! ($r->type === RecipientType::Role && $r->value === $role),
        ));
        $changes = match (true) {
            // Règle coupée : on la rallume pour ce seul rôle.
            $on && ! $rule->active => ['recipients' => [Recipient::role($role)->toArray()], 'active' => true],
            $on => ['recipients' => array_map(fn (Recipient $r): array => $r->toArray(), [...$rule->recipients, Recipient::role($role)])],
            // Plus personne : la règle se coupe (une règle garde toujours un destinataire).
            $others === [] => ['active' => false],
            default => ['recipients' => array_map(fn (Recipient $r): array => $r->toArray(), $others)],
        };
        $this->update->handle($code, $branchId, $changes, $by);
    }

    /**
     * @return list<string>
     */
    private static function roleValues(Rule $rule): array
    {
        $roles = [];
        foreach ($rule->recipients as $recipient) {
            if ($recipient->type === RecipientType::Role) {
                $roles[] = $recipient->value;
            }
        }

        return $roles;
    }
}
