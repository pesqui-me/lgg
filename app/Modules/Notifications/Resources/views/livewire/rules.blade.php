<div class="grid gap-6">
    <div>
        <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('notifications::notifications.rules.title') }}</h1>
        <p class="mt-1 text-ink-muted">
            {{ __('notifications::notifications.rules.scope', ['scope' => $scopeName]) }}
            {{ $isBranch ? __('notifications::notifications.rules.scope_branch') : __('notifications::notifications.rules.scope_organization') }}
        </p>
    </div>

    @if ($error !== '')
        <x-ui.alert tone="danger">{{ $error }}</x-ui.alert>
    @endif

    @foreach ($groups as $module => $rows)
        <x-ui.card :title="__($module.'::notifications.module')" flush wire:key="m-{{ $module }}">
            <ul class="divide-y divide-line">
                @foreach ($rows as $row)
                    @php($rule = $row->rule)
                    @php($ruleRoles = $this->roles($rule))
                    <li wire:key="rule-{{ $rule->code }}" @class(['grid gap-4 px-4 py-5 sm:px-6', 'opacity-60' => ! $rule->active])>
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold leading-snug">{{ $row->label }}</p>
                                <p class="mt-0.5 flex flex-wrap items-center gap-2 text-sm text-ink-muted">
                                    @if ($rule->mandatory)
                                        <x-ui.badge>{{ __('notifications::notifications.rules.mandatory') }}</x-ui.badge>
                                    @endif
                                    @if ($row->overridden)
                                        <x-ui.badge tone="brand">{{ $isBranch ? __('notifications::notifications.rules.overridden_branch') : __('notifications::notifications.rules.overridden') }}</x-ui.badge>
                                    @endif
                                    @if ($rule->escalateAfterHours)
                                        <span>{{ __('notifications::notifications.rules.escalation', ['hours' => $rule->escalateAfterHours, 'role' => __('identity::identity.roles.'.$rule->escalateToRole)]) }}</span>
                                    @endif
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                @if ($row->overridden)
                                    <button type="button" wire:click="resetRule('{{ $rule->code }}')" class="text-sm font-medium text-brand-ink hover:underline">{{ __('notifications::notifications.rules.reset') }}</button>
                                @endif
                                @unless ($rule->mandatory)
                                    <button type="button" role="switch" aria-checked="{{ $rule->active ? 'true' : 'false' }}" wire:click="toggleActive('{{ $rule->code }}')"
                                            class="inline-flex items-center gap-2 text-sm font-medium">
                                        <span @class(['relative h-6 w-10 rounded-full transition-colors', 'bg-brand' => $rule->active, 'bg-line-control' => ! $rule->active])>
                                            <span @class(['absolute top-0.5 size-5 rounded-full bg-surface shadow-float transition-all', 'left-[18px]' => $rule->active, 'left-0.5' => ! $rule->active])></span>
                                        </span>
                                        {{ $rule->active ? __('notifications::notifications.rules.active') : __('notifications::notifications.rules.inactive') }}
                                    </button>
                                @endunless
                            </div>
                        </div>

                        <div class="grid gap-3 lg:grid-cols-[auto_1fr] lg:items-center lg:gap-x-6">
                            <p class="text-[13px] font-semibold tracking-wide">{{ __('notifications::notifications.rules.who') }}</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($rule->recipients as $recipient)
                                    @if ($recipient->type->value === 'subject')
                                        <x-ui.badge tone="info" class="h-9 px-3 text-sm">{{ __('notifications::notifications.rules.subject') }}</x-ui.badge>
                                    @endif
                                @endforeach
                                @foreach ($roles as $role)
                                    @php($on = in_array($role->value, $ruleRoles, true))
                                    <button type="button" wire:click="toggleRole('{{ $rule->code }}', '{{ $role->value }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                            @class(['h-9 rounded-sm border px-3 text-sm font-medium', 'border-brand bg-brand-soft text-brand-ink' => $on, 'border-line-control bg-surface text-ink-muted hover:text-ink' => ! $on])>
                                        {{ __('identity::identity.roles.'.$role->value) }}
                                    </button>
                                @endforeach
                            </div>

                            <p class="text-[13px] font-semibold tracking-wide">{{ __('notifications::notifications.rules.how') }}</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($channels as $channel)
                                    @php($on = in_array($channel, $rule->channels, true))
                                    @php($isReady = in_array($channel, $ready, true))
                                    <button type="button" wire:click="toggleChannel('{{ $rule->code }}', '{{ $channel->value }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                            @disabled($isBranch || ! $isReady)
                                            @class(['h-9 rounded-sm border px-3 text-sm font-medium disabled:cursor-not-allowed', 'border-brand bg-brand-soft text-brand-ink' => $on, 'border-line-control bg-surface text-ink-muted hover:text-ink disabled:hover:text-ink-muted' => ! $on])>
                                        {{ __('notifications::notifications.channels.'.$channel->value) }}
                                        @unless ($isReady)
                                            <span class="text-xs">· {{ __('notifications::notifications.rules.soon') }}</span>
                                        @endunless
                                    </button>
                                @endforeach
                            </div>

                            <label for="timing-{{ $rule->code }}" class="text-[13px] font-semibold tracking-wide">{{ __('notifications::notifications.rules.when') }}</label>
                            <div>
                                <select id="timing-{{ $rule->code }}" wire:change="setTiming('{{ $rule->code }}', $event.target.value)"
                                        class="h-9 rounded-sm border border-line-control bg-surface px-2 text-sm">
                                    @foreach ($timings as $timing)
                                        <option value="{{ $timing->value }}" @selected($rule->timing === $timing)>{{ __('notifications::notifications.timing.'.$timing->value) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @endforeach
</div>
