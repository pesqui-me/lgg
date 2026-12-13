<div class="min-w-0">
    @if ($chrome)
        @if ($canSeeAll || count($branches) > 1)
            <label for="branch-switcher" class="block rounded-sm bg-on-chrome/6 px-3 pb-1 pt-2">
                <span class="block text-[11px] font-bold uppercase tracking-[.08em] text-on-chrome-subtle">{{ __('identity::auth.branch.label') }}</span>
                <span class="relative block">
                    <select id="branch-switcher" wire:model.live="selected" class="h-8 w-full cursor-pointer appearance-none truncate bg-transparent pr-6 text-[15px] font-bold text-on-chrome focus-visible:outline-brand">
                        @if ($canSeeAll)
                            <option value="" class="text-ink">{{ __('identity::auth.branch.all') }}</option>
                        @endif
                        @foreach ($branches as $id => $name)
                            <option value="{{ $id }}" class="text-ink">{{ $name }}</option>
                        @endforeach
                    </select>
                    <x-ui.icon name="chevron-down" :size="16" class="pointer-events-none absolute right-0 top-2 text-on-chrome-subtle" />
                </span>
            </label>
        @elseif (count($branches) === 1)
            <div class="rounded-sm bg-on-chrome/6 px-3 py-2">
                <p class="text-[11px] font-bold uppercase tracking-[.08em] text-on-chrome-subtle">{{ __('identity::auth.branch.label') }}</p>
                <p class="truncate text-[15px] font-bold text-on-chrome">{{ reset($branches) }}</p>
            </div>
        @endif
    @else
        @if ($canSeeAll || count($branches) > 1)
            <label class="sr-only" for="branch-switcher">{{ __('identity::auth.branch.label') }}</label>
            <select id="branch-switcher" wire:model.live="selected" class="h-9 w-full max-w-[9.5rem] truncate rounded-sm border sm:max-w-[14rem] border-line-control bg-surface px-2 text-sm">
                @if ($canSeeAll)
                    <option value="">{{ __('identity::auth.branch.all') }}</option>
                @endif
                @foreach ($branches as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        @elseif (count($branches) === 1)
            <span class="block truncate text-sm font-medium text-ink-muted">{{ reset($branches) }}</span>
        @endif
    @endif
</div>
