<div class="grid gap-6">
    <div>
        <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('notifications::notifications.preferences.title') }}</h1>
        <p class="mt-1 text-ink-muted">{{ __('notifications::notifications.preferences.intro') }}</p>
    </div>

    <x-ui.card :title="__('notifications::notifications.preferences.rules_title')" flush>
        <ul class="divide-y divide-line">
            @forelse ($rows as $row)
                <li wire:key="r-{{ $row->code }}" class="grid gap-3 px-4 py-4 sm:grid-cols-[1fr_auto] sm:items-center sm:px-6">
                    <div class="min-w-0">
                        <p class="font-medium leading-snug">{{ $row->label }}</p>
                        @if ($row->mandatory)
                            <p class="mt-0.5 text-sm text-ink-muted">{{ __('notifications::notifications.preferences.mandatory') }}</p>
                        @elseif ($row->muted)
                            <p class="mt-0.5 text-sm text-ink-muted">{{ __('notifications::notifications.preferences.muted') }}</p>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach ($row->available as $channel)
                            <button type="button" wire:click="toggleChannel('{{ $row->code }}', '{{ $channel->value }}')"
                                    aria-pressed="{{ $row->receives($channel) ? 'true' : 'false' }}" @disabled($row->mandatory)
                                    @class([
                                        'inline-flex h-9 items-center gap-1.5 rounded-sm border px-3 text-sm font-medium transition-colors disabled:cursor-not-allowed',
                                        'border-brand bg-brand-soft text-brand-ink' => $row->receives($channel),
                                        'border-line-control bg-surface text-ink-muted hover:text-ink' => ! $row->receives($channel),
                                    ])>
                                @if ($row->receives($channel))
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                                @endif
                                {{ __('notifications::notifications.channels.'.$channel->value) }}
                            </button>
                        @endforeach
                        @unless ($row->mandatory)
                            <button type="button" wire:click="toggleMuted('{{ $row->code }}')" class="h-9 px-2 text-sm font-medium text-brand-ink hover:underline">
                                {{ $row->muted ? __('notifications::notifications.preferences.unmute') : __('notifications::notifications.preferences.mute') }}
                            </button>
                        @endunless
                    </div>
                </li>
            @empty
                <li class="px-6 py-10 text-center text-ink-muted">{{ __('notifications::notifications.preferences.empty') }}</li>
            @endforelse
        </ul>
    </x-ui.card>

    <x-ui.card :title="__('notifications::notifications.preferences.quiet_title')">
        <form wire:submit="saveQuietHours" class="grid gap-4">
            <p class="text-ink-muted">{{ __('notifications::notifications.preferences.quiet_intro') }}</p>
            <label class="flex items-center gap-2 text-[15px]">
                <input type="checkbox" wire:model="quietEnabled" class="size-5 rounded-xs border-line-control accent-[var(--ng-brand)]">
                {{ __('notifications::notifications.preferences.quiet_enabled') }}
            </label>
            <div class="grid max-w-md grid-cols-2 gap-4">
                <x-ui.input name="quietStart" type="time" wire:model="quietStart" :label="__('notifications::notifications.preferences.quiet_start')" required />
                <x-ui.input name="quietEnd" type="time" wire:model="quietEnd" :label="__('notifications::notifications.preferences.quiet_end')" required />
            </div>
            <div class="flex items-center gap-3">
                <x-ui.button type="submit" wire:loading.attr="disabled">{{ __('notifications::notifications.preferences.save') }}</x-ui.button>
                @if ($saved)
                    <p class="text-sm font-medium text-success" role="status">{{ __('notifications::notifications.preferences.saved') }}</p>
                @endif
            </div>
        </form>
    </x-ui.card>
</div>
