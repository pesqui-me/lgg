<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('notifications::notifications.inbox.title') }}</h1>
        <div class="flex flex-wrap gap-2">
            @if ($unread > 0)
                <x-ui.button variant="secondary" wire:click="markAllRead">{{ __('notifications::notifications.inbox.mark_all') }}</x-ui.button>
            @endif
            <x-ui.button variant="ghost" :href="route('notifications.preferences')">{{ __('notifications::notifications.preferences.link') }}</x-ui.button>
        </div>
    </div>

    <div class="mb-4 inline-flex rounded-sm border border-line-control bg-surface p-1" role="tablist">
        @foreach (['all' => __('notifications::notifications.inbox.tab_all'), 'todo' => __('notifications::notifications.inbox.tab_todo', ['count' => $todo])] as $value => $label)
            <button type="button" role="tab" wire:click="$set('tab', '{{ $value }}')" aria-selected="{{ $tab === $value ? 'true' : 'false' }}"
                    @class(['rounded-xs px-4 py-1.5 text-sm font-medium', 'bg-brand-soft text-brand-ink' => $tab === $value, 'text-ink-muted hover:text-ink' => $tab !== $value])>{{ $label }}</button>
        @endforeach
    </div>

    <x-ui.card flush>
        <ul class="divide-y divide-line">
            @forelse ($items as $item)
                <li wire:key="n-{{ $item->id }}" class="flex flex-col gap-2 px-4 py-4 sm:flex-row sm:items-start sm:gap-4 sm:px-6">
                    <span @class(['mt-2 hidden size-2 shrink-0 rounded-full sm:block', 'bg-brand' => ! $item->isRead]) aria-hidden="true"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p @class(['leading-snug', 'font-semibold' => ! $item->isRead])>{{ $item->title }}</p>
                            {{-- Un seul « À traiter » : il disparaît une fois l'action faite ; « Urgent » reste. --}}
                            @if ($item->importance->value === 'urgent')
                                <x-ui.badge tone="danger">{{ __('notifications::notifications.importance.urgent') }}</x-ui.badge>
                            @endif
                            @if ($item->isOpenAction)
                                <x-ui.badge tone="brand">{{ __('notifications::notifications.inbox.open_action') }}</x-ui.badge>
                            @endif
                        </div>
                        <p class="mt-1 text-[15px] text-ink-muted">{{ $item->body }}</p>
                        <p class="mt-1 text-xs text-ink-muted"><time datetime="{{ $item->createdAt->toIso8601String() }}">{{ $item->createdAt->diffForHumans() }}</time></p>
                    </div>
                    <div class="flex shrink-0 flex-wrap items-center gap-3 self-start">
                        @if ($item->link !== null)
                            <a href="{{ $item->link }}" wire:navigate class="inline-flex items-center gap-1 text-sm font-semibold text-brand-ink hover:underline">{{ __('notifications::notifications.inbox.open') }}<x-ui.icon name="arrow-right" :size="15" /></a>
                        @endif
                        @unless ($item->isRead)
                            <button type="button" wire:click="markRead('{{ $item->id }}')" class="text-sm font-medium text-brand-ink hover:underline">{{ __('notifications::notifications.inbox.mark_read') }}</button>
                        @endunless
                    </div>
                </li>
            @empty
                <li class="px-6 py-12 text-center text-ink-muted">{{ $tab === 'todo' ? __('notifications::notifications.inbox.empty_todo') : __('notifications::notifications.inbox.empty') }}</li>
            @endforelse
        </ul>
    </x-ui.card>

    <div class="mt-4">{{ $items->links() }}</div>
</div>
