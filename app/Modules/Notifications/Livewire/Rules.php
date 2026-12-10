<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire;

use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Actions\ResetRule;
use App\Modules\Notifications\Actions\UpdateRule;
use App\Modules\Notifications\Channels\ChannelRegistry;
use App\Modules\Notifications\Exceptions\InvalidRule;
use App\Modules\Notifications\Queries\EffectiveRules;
use App\Modules\Notifications\Queries\RuleOverview;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Notifications\Channel;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\RecipientType;
use App\Support\Notifications\Rule;
use App\Support\Notifications\Timing;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Règles de notification pour la direction : au niveau de l'organisation (vue consolidée)
 * ou de la succursale choisie dans l'en-tête. Une succursale règle les destinataires,
 * le moment et l'activation ; l'organisation règle aussi les canaux.
 */
#[Layout('layouts::admin')]
final class Rules extends Component
{
    public string $error = '';

    public function mount(): void
    {
        $this->authorizeScope();
    }

    public function toggleRole(string $code, string $role, EffectiveRules $rules, UpdateRule $update): void
    {
        $rule = $this->rule($rules, $code);
        $target = Role::tryFrom($role);
        if ($rule === null || $target === null) {
            return;
        }

        $has = in_array($target->value, $this->roles($rule), true);
        $recipients = $has
            ? array_values(array_filter($rule->recipients, fn (Recipient $r): bool => ! ($r->type === RecipientType::Role && $r->value === $target->value)))
            : [...$rule->recipients, Recipient::role($target->value)];

        if ($recipients === []) {
            $this->error = Translate::text('notifications::notifications.rules.need_recipient');

            return;
        }

        $this->save($code, ['recipients' => array_map(fn (Recipient $r): array => $r->toArray(), $recipients)], $update);
    }

    public function toggleChannel(string $code, string $channel, EffectiveRules $rules, UpdateRule $update): void
    {
        $rule = $this->rule($rules, $code);
        $target = Channel::tryFrom($channel);
        if ($rule === null || $target === null || $this->branchId() !== null) {
            return;
        }

        $channels = in_array($target, $rule->channels, true)
            ? array_values(array_filter($rule->channels, fn (Channel $c): bool => $c !== $target))
            : [...$rule->channels, $target];

        if ($channels === []) {
            $this->error = Translate::text('notifications::notifications.rules.need_channel');

            return;
        }

        $this->save($code, ['channels' => array_map(fn (Channel $c): string => $c->value, $channels)], $update);
    }

    public function setTiming(string $code, string $timing, UpdateRule $update): void
    {
        if (Timing::tryFrom($timing) !== null) {
            $this->save($code, ['timing' => $timing], $update);
        }
    }

    public function toggleActive(string $code, EffectiveRules $rules, UpdateRule $update): void
    {
        $rule = $this->rule($rules, $code);
        if ($rule !== null) {
            $this->save($code, ['active' => ! $rule->active], $update);
        }
    }

    public function resetRule(string $code, ResetRule $reset): void
    {
        $this->authorizeScope();
        $reset->handle($code, $this->branchId());
        $this->error = '';
    }

    public function render(RuleOverview $overview, Branches $branches, ChannelRegistry $registry): View
    {
        $branchId = $this->branchId();

        return view('notifications::livewire.rules', [
            'groups' => $overview->byModule($branchId),
            'scopeName' => $branchId === null
                ? Translate::text('notifications::notifications.rules.organization')
                : ($branches->names([$branchId])[$branchId] ?? ''),
            'isBranch' => $branchId !== null,
            'roles' => Role::cases(),
            'channels' => Channel::cases(),
            'ready' => array_values(array_filter(
                Channel::cases(),
                fn (Channel $c): bool => $c === Channel::InApp || $registry->driver($c) !== null,
            )),
            'timings' => Timing::cases(),
        ])->title(Translate::text('notifications::notifications.rules.title'));
    }

    /**
     * @return list<string>
     */
    public function roles(Rule $rule): array
    {
        $roles = [];
        foreach ($rule->recipients as $recipient) {
            if ($recipient->type === RecipientType::Role) {
                $roles[] = $recipient->value;
            }
        }

        return $roles;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function save(string $code, array $changes, UpdateRule $update): void
    {
        $this->authorizeScope();
        $this->error = '';

        try {
            $update->handle($code, $this->branchId(), $changes, is_int(auth()->id()) ? auth()->id() : null);
        } catch (InvalidRule $e) {
            $this->error = $e->getMessage();
        }
    }

    private function rule(EffectiveRules $rules, string $code): ?Rule
    {
        return $rules->find($code, $this->branchId());
    }

    private function branchId(): ?int
    {
        return app(BranchContext::class)->id();
    }

    private function authorizeScope(): void
    {
        $permission = $this->branchId() === null
            ? Permission::NotificationsManageRules
            : Permission::NotificationsManageBranchRules;

        abort_unless(Gate::allows($permission->value), 403);
    }
}
