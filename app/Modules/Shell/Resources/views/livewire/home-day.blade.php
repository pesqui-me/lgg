<div wire:poll.60s.visible>
    <x-ui.panel :title="__('shell::shell.home.day.title', ['branch' => $branch])"
                :subtitle="$hasUsual ? __('shell::shell.home.day.subtitle', ['weekday' => $weekday]) : __('shell::shell.home.day.no_history')">
        <dl class="grid grid-cols-2 gap-2 xl:grid-cols-4">
            @foreach ($figures as $f)
                <div class="flex flex-col rounded-sm bg-surface-sunken px-3 py-3">
                    <dt class="text-[13px] font-semibold text-ink-muted">{{ $f->label }}</dt>
                    <dd @class(['mt-1 font-extrabold leading-none ng-condensed ng-tabular [overflow-wrap:anywhere]', 'text-[26px]' => $f->figure->isMoney(), 'text-[34px]' => ! $f->figure->isMoney()])>{{ $f->value }}</dd>
                    <dd class="mt-2 flex min-h-6 flex-wrap items-center gap-x-2 gap-y-1 text-xs text-ink-muted">
                        @if ($f->delta !== null)
                            <x-ui.delta :delta="$f->delta" />
                        @endif
                        @if ($f->usualText !== null)
                            <span>{{ __('shell::shell.home.day.usual', ['value' => $f->usualText]) }}</span>
                        @elseif (! $f->figure->comparable)
                            <span>{{ __('shell::shell.home.day.now') }}</span>
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </x-ui.panel>
</div>
