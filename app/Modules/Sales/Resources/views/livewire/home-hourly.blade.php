<div wire:poll.60s.visible>
    <x-ui.panel :title="__('sales::sales.home.hourly_title')" :subtitle="$hasUsual ? __('sales::sales.home.hourly_subtitle', ['weekday' => $weekday]) : __('sales::sales.home.hourly_no_history')">
        @if ($empty)
            <p class="py-6 text-center text-ink-muted">{{ __('sales::sales.home.hourly_empty') }}</p>
        @else
            <div x-data="{ tip: null }" class="relative">
                {{-- Barres : aujourd'hui ; trait : le même jour habituel. Survol = détail de l'heure. --}}
                <div class="relative flex h-40 items-end gap-0.5 border-b border-line" role="img" aria-label="{{ __('sales::sales.home.hourly_title') }}">
                    <span aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-0 border-t border-dashed border-line"></span>
                    <span aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-1/2 border-t border-dashed border-line"></span>
                    @foreach ($bars as $bar)
                        <div class="relative flex h-full flex-1 items-end justify-center"
                             x-on:mouseenter="tip = @js(['label' => $bar['label'], 'value' => $bar['valueText'], 'usual' => $bar['usualText'], 'x' => $loop->index / max(1, count($bars) - 1)])"
                             x-on:mouseleave="tip = null">
                            @if ($bar['value'] !== null && $bar['value'] > 0)
                                <span @class(['w-full max-w-6 rounded-t-[4px]', 'bg-brand' => ! $bar['current'], 'bg-brand-strong' => $bar['current']])
                                      style="height: {{ max(2, round($bar['value'] / $max * 100, 1)) }}%"></span>
                            @endif
                            @if ($bar['usual'] !== null && $bar['usual'] > 0)
                                <span aria-hidden="true" class="absolute inset-x-0.5 h-0.5 rounded-full bg-ink" style="bottom: {{ round($bar['usual'] / $max * 100, 1) }}%"></span>
                            @endif
                        </div>
                    @endforeach
                </div>
                <div class="mt-1.5 flex gap-0.5 text-[11px] text-ink-muted" aria-hidden="true">
                    @foreach ($bars as $bar)
                        <span class="flex-1 text-center ng-tabular">{{ $bar['hour'] % 3 === 0 ? $bar['label'] : '' }}</span>
                    @endforeach
                </div>

                <div x-cloak x-show="tip" x-transition.opacity.duration.100ms
                     class="pointer-events-none absolute -top-2 z-10 min-w-40 -translate-x-1/2 -translate-y-full rounded-sm bg-chrome px-3 py-2 text-[13px] text-on-chrome shadow-[var(--ng-shadow-float)]"
                     x-bind:style="tip ? `left: calc(${Math.min(0.9, Math.max(0.1, tip.x)) * 100}%)` : ''">
                    <p class="font-semibold" x-text="tip?.label"></p>
                    <p x-show="tip?.value"><span class="text-on-chrome-muted">{{ __('sales::sales.home.today') }} :</span> <span class="ng-tabular" x-text="tip?.value"></span></p>
                    <p x-show="tip?.usual"><span class="text-on-chrome-muted">{{ __('sales::sales.home.usual') }} :</span> <span class="ng-tabular" x-text="tip?.usual"></span></p>
                </div>

                <ul class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-[13px] text-ink-muted">
                    <li class="flex items-center gap-2"><span aria-hidden="true" class="size-3 rounded-[3px] bg-brand"></span>{{ __('sales::sales.home.today') }}</li>
                    @if ($hasUsual)
                        <li class="flex items-center gap-2"><span aria-hidden="true" class="h-0.5 w-4 rounded-full bg-ink"></span>{{ __('sales::sales.home.usual_weekday', ['weekday' => $weekday]) }}</li>
                    @endif
                </ul>

                <table class="sr-only">
                    <caption>{{ __('sales::sales.home.hourly_title') }}</caption>
                    <thead><tr><th>{{ __('sales::sales.home.hour') }}</th><th>{{ __('sales::sales.home.today') }}</th><th>{{ __('sales::sales.home.usual') }}</th></tr></thead>
                    <tbody>
                        @foreach ($bars as $bar)
                            <tr><td>{{ $bar['label'] }}</td><td>{{ $bar['valueText'] ?? '—' }}</td><td>{{ $bar['usualText'] ?? '—' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panel>
</div>
