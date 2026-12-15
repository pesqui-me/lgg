<div wire:poll.60s.visible>
    <x-ui.panel :title="__('notifications::notifications.home.decide_title')" :flush="$items !== []">
        @if ($total > 0)
            <x-slot:actions>
                <span class="rounded-full bg-brand px-2 py-0.5 text-[13px] font-bold text-on-brand ng-tabular">{{ $total }}</span>
            </x-slot:actions>
        @endif

        @if ($items === [])
            <p class="text-ink-muted">{{ __('notifications::notifications.home.decide_none') }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($items as $item)
                    <li wire:key="decide-{{ $item->id }}">
                        <a href="{{ $item->link ?? route('notifications.inbox', ['vue' => 'todo']) }}" wire:navigate class="ng-press flex gap-3 px-4 py-3 hover:bg-surface-sunken sm:px-5">
                            <span aria-hidden="true" class="mt-1.5 size-2 shrink-0 rounded-full bg-brand"></span>
                            <span class="min-w-0">
                                <span class="block font-semibold leading-snug">{{ $item->title }}</span>
                                <span class="line-clamp-2 text-sm text-ink-muted">{{ $item->body }}</span>
                                <span class="mt-0.5 block text-xs text-ink-muted">{{ $item->createdAt->locale($locale)->diffForHumans() }}</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($total > count($items))
                <a href="{{ route('notifications.inbox', ['vue' => 'todo']) }}" wire:navigate class="flex items-center justify-center gap-1.5 border-t border-line px-4 py-3 text-sm font-semibold hover:bg-surface-sunken">
                    {{ __('notifications::notifications.home.decide_all', ['count' => $total]) }}<x-ui.icon name="arrow-right" :size="16" />
                </a>
            @endif
        @endif
    </x-ui.panel>
</div>
