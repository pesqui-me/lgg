<div wire:poll.60s.visible>
    <x-ui.panel :title="__('entitlements::entitlements.entries.today_title')" :flush="$rows !== []">
        <x-slot:actions>
            <span class="text-[26px] font-extrabold leading-none ng-condensed ng-tabular" aria-label="{{ trans_choice('entitlements::entitlements.entries.today_count', $count, ['count' => $count]) }}">{{ $count }}</span>
        </x-slot:actions>

        @if ($rows === [])
            <p class="text-ink-muted">{{ __('entitlements::entitlements.entries.today_none') }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($rows as $row)
                    <li wire:key="entry-{{ $row['id'] }}">
                        <a @if ($row['url']) href="{{ $row['url'] }}" wire:navigate @endif class="ng-press grid grid-cols-[3rem_minmax(0,1fr)] items-center gap-3 px-4 py-2 hover:bg-surface-sunken sm:px-5">
                            <span class="text-sm text-ink-muted ng-tabular">{{ $row['time'] }}</span>
                            <span class="min-w-0">
                                <span @class(['block truncate font-semibold', 'text-ink-muted line-through' => $row['undone']])>{{ $row['name'] }}</span>
                                <span @class(['block truncate text-[13px]', 'text-ink-muted' => ! $row['low'], 'font-semibold text-warning' => $row['low']])>{{ $row['what'] }}</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($more > 0)
                <p class="border-t border-line px-4 py-2.5 text-sm text-ink-muted sm:px-5">{{ trans_choice('entitlements::entitlements.entries.today_more', $more, ['count' => $more]) }}</p>
            @endif
        @endif
    </x-ui.panel>
</div>
