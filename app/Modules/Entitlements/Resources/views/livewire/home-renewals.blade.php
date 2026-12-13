<div wire:poll.120s.visible>
    <x-ui.panel :title="__('entitlements::entitlements.home.renewals_title')">
        @if ($total === 0)
            <p class="text-ink-muted">{{ __('entitlements::entitlements.home.renewals_none', ['days' => $days]) }}</p>
        @else
            <p class="text-[15px] leading-snug">
                <span class="mr-1 text-[30px] font-extrabold leading-none ng-condensed ng-tabular">{{ $total }}</span>
                {{ trans_choice('entitlements::entitlements.home.renewals_count', $total, ['days' => $days]) }}@if ($today > 0), {{ trans_choice('entitlements::entitlements.home.renewals_today', $today, ['count' => $today]) }}@endif.
            </p>
            <div class="mt-3 flex items-center">
                @foreach ($faces as $face)
                    <span title="{{ $face['name'] }}" class="-ml-1.5 flex size-9 items-center justify-center rounded-full border-2 border-surface bg-brand-soft text-[13px] font-bold text-brand-ink first:ml-0">{{ $face['initials'] }}</span>
                @endforeach
                @if ($more > 0)
                    <span class="-ml-1.5 flex size-9 items-center justify-center rounded-full border-2 border-surface bg-surface-sunken text-[13px] font-bold text-ink-muted">+{{ $more }}</span>
                @endif
            </div>
            <x-ui.button variant="secondary" :href="route('entitlements.renewals')" wire:navigate class="mt-4 w-full">
                {{ __('entitlements::entitlements.home.renewals_open') }}<x-ui.icon name="arrow-right" :size="18" />
            </x-ui.button>
        @endif
    </x-ui.panel>
</div>
