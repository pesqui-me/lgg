<div class="relative" x-data="{ open: false }" x-on:keydown.escape.window="open = false" x-on:click.outside="open = false" wire:poll.60s>
    <button type="button" class="relative rounded-sm p-2 hover:bg-surface-sunken" x-on:click="open = !open" :aria-expanded="open" aria-controls="cloche-panneau">
        <span class="sr-only">{{ trans_choice('notifications::notifications.bell.label', $unread, ['count' => $unread]) }}</span>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.27 21a2 2 0 0 0 3.46 0"/><path d="M3.26 15.33A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.67C19.41 13.96 18 12.5 18 8A6 6 0 0 0 6 8c0 4.5-1.41 5.96-2.74 7.33"/></svg>
        @if ($unread > 0)
            <span class="absolute -right-0.5 -top-0.5 min-w-5 rounded-full bg-hot px-1 text-center text-[11px] font-bold leading-5 text-on-hot ng-tabular" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>
        @endif
    </button>

    <div id="cloche-panneau" x-cloak x-show="open" x-transition.opacity.duration.150ms
         class="absolute right-0 top-11 z-40 w-[22rem] max-sm:fixed max-sm:inset-x-3 max-sm:top-16 max-sm:w-auto rounded-md border border-line bg-surface shadow-float">
        <div class="flex items-center justify-between border-b border-line px-4 py-3">
            <p class="font-semibold">{{ __('notifications::notifications.inbox.title') }}</p>
            @if ($unread > 0)
                <button type="button" wire:click="markAllRead" class="text-sm font-medium text-brand-ink hover:underline">{{ __('notifications::notifications.inbox.mark_all') }}</button>
            @endif
        </div>
        <ul class="max-h-96 divide-y divide-line overflow-y-auto">
            @forelse ($items as $item)
                <li>
                    {{-- Une notification qui dit où traiter (fiche client…) y mène d'un clic. --}}
                    <{{ $item->link !== null ? 'a' : 'div' }} @if ($item->link !== null) href="{{ $item->link }}" wire:navigate @endif @class(['flex gap-3 px-4 py-3', 'hover:bg-surface-sunken' => $item->link !== null])>
                        <span @class(['mt-2 size-2 shrink-0 rounded-full', 'bg-brand' => ! $item->isRead, 'bg-transparent' => $item->isRead]) aria-hidden="true"></span>
                        <span class="min-w-0">
                            <span @class(['block text-sm leading-snug', 'font-semibold' => ! $item->isRead])>{{ $item->title }}</span>
                            <span class="mt-0.5 line-clamp-2 text-sm text-ink-muted">{{ $item->body }}</span>
                            <span class="mt-1 block text-xs text-ink-muted"><time datetime="{{ $item->createdAt->toIso8601String() }}">{{ $item->createdAt->diffForHumans() }}</time></span>
                        </span>
                    </{{ $item->link !== null ? 'a' : 'div' }}>
                </li>
            @empty
                <li class="px-4 py-8 text-center text-sm text-ink-muted">{{ __('notifications::notifications.inbox.empty') }}</li>
            @endforelse
        </ul>
        <a href="{{ route('notifications.inbox') }}" class="block border-t border-line px-4 py-3 text-center text-sm font-medium text-brand-ink hover:bg-surface-sunken">{{ __('notifications::notifications.inbox.see_all') }}</a>
    </div>
</div>
