<div wire:poll.60s.visible>
    <x-ui.panel :title="__('sales::sales.home.my_day')">
        @if ($mine)
            <dl class="grid grid-cols-2 gap-2">
                <div class="rounded-sm bg-surface-sunken px-3 py-2.5">
                    <dt class="text-[13px] font-semibold text-ink-muted">{{ __('sales::sales.home.my_sales') }}</dt>
                    <dd class="mt-1 text-[30px] font-extrabold leading-none ng-condensed ng-tabular">{{ $mine['sales'] }}</dd>
                </div>
                <div class="rounded-sm bg-surface-sunken px-3 py-2.5">
                    <dt class="text-[13px] font-semibold text-ink-muted">{{ __('sales::sales.home.my_cashed') }}</dt>
                    <dd class="mt-1 text-[22px] font-extrabold leading-tight ng-condensed ng-tabular">{{ $mine['cashed']->format(app()->getLocale()) }}</dd>
                </div>
            </dl>
        @endif
    </x-ui.panel>
</div>
