<div wire:poll.60s.visible>
    <x-ui.panel :title="__('sales::sales.home.recent_title')" :flush="$rows !== []">
        @if ($rows !== [])
            <x-slot:actions>
                <a href="{{ route('sales.index') }}" wire:navigate class="ng-press inline-flex h-9 items-center gap-1 rounded-sm px-2 text-sm font-semibold text-ink-muted hover:bg-surface-sunken hover:text-ink">
                    {{ __('sales::sales.home.recent_all') }}<x-ui.icon name="chevron-right" :size="16" />
                </a>
            </x-slot:actions>
        @endif

        @if ($rows === [])
            <p class="text-ink-muted">{{ __('sales::sales.home.recent_none') }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($rows as $row)
                    <li wire:key="recent-{{ $row['id'] }}">
                        <a href="{{ route('sales.show', $row['id']) }}" wire:navigate class="ng-press grid grid-cols-[3.25rem_minmax(0,1fr)_auto] items-center gap-3 px-4 py-2.5 hover:bg-surface-sunken sm:grid-cols-[3.25rem_minmax(0,1fr)_auto_6.5rem] sm:px-5">
                            <span class="text-sm text-ink-muted ng-tabular">{{ $row['time'] }}</span>
                            <span class="min-w-0">
                                <span class="block truncate font-semibold">{{ $row['client'] }}</span>
                                <span class="block font-mono text-xs tracking-wider text-ink-muted">{{ $row['reference'] }}</span>
                            </span>
                            <span class="text-right font-semibold ng-tabular">{{ $row['total'] }}</span>
                            <span class="hidden text-right sm:block"><x-ui.badge :tone="$row['status']->tone()">{{ $row['status']->label() }}</x-ui.badge></span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($more > 0)
                <p class="border-t border-line px-4 py-2.5 text-sm text-ink-muted sm:px-5">{{ trans_choice('sales::sales.home.recent_more', $more, ['count' => $more]) }}</p>
            @endif
        @endif
    </x-ui.panel>
</div>
