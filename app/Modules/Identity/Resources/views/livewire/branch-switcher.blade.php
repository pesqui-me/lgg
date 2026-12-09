<div class="min-w-0">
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
</div>
