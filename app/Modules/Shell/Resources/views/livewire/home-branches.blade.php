<div wire:poll.120s.visible class="grid gap-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-[17px] font-[650]">{{ __('shell::shell.home.branches.title') }}</h2>
        <div class="flex gap-1 rounded-sm bg-surface-sunken p-1" role="tablist" aria-label="{{ __('shell::shell.home.branches.period') }}">
            @foreach ($periods as $p)
                <button type="button" role="tab" aria-selected="{{ $current === $p ? 'true' : 'false' }}" wire:click="$set('period', '{{ $p->value }}')"
                        @class(['ng-press h-9 rounded-xs px-3.5 text-sm font-semibold', 'bg-surface text-ink shadow-[0_1px_2px_rgba(0,0,0,.08)]' => $current === $p, 'text-ink-muted hover:text-ink' => $current !== $p])>
                    {{ __('shell::shell.home.branches.periods.'.$p->value) }}
                </button>
            @endforeach
        </div>
    </div>

    <div wire:loading.class="opacity-60" class="grid gap-4 transition-opacity">
        @if ($totals !== [])
            <section class="rounded-md bg-chrome p-4 text-on-chrome sm:p-5">
                <p class="text-[13px] font-semibold uppercase tracking-wider text-on-chrome-muted">{{ __('shell::shell.home.branches.all') }}</p>
                <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-4 sm:grid-cols-4">
                    @foreach ($totals as $f)
                        <div @class(['col-span-2 sm:col-span-1' => $f->figure->isMoney()])>
                            <dt class="text-[13px] text-on-chrome-muted">{{ $f->label }}</dt>
                            <dd @class(['font-extrabold leading-tight ng-condensed ng-tabular', 'text-[26px]' => $f->figure->isMoney(), 'text-[32px]' => ! $f->figure->isMoney()])>{{ $f->value }}</dd>
                            @if ($f->delta !== null)
                                <dd class="mt-1"><x-ui.delta :delta="$f->delta" /></dd>
                            @endif
                        </div>
                    @endforeach
                </dl>
                <p class="mt-3 text-xs text-on-chrome-muted">{{ __('shell::shell.home.branches.versus.'.$current->value) }}</p>
            </section>
        @endif

        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($cards as $card)
                <section wire:key="branch-{{ $card['id'] }}" class="flex flex-col rounded-md border border-line bg-surface p-4 sm:p-5">
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="text-[22px] font-extrabold leading-tight ng-condensed">{{ $card['name'] }}</h3>
                        @if ($card['todos'] > 0)
                            <x-ui.badge tone="brand">{{ trans_choice('shell::shell.home.branches.todos', $card['todos'], ['count' => $card['todos']]) }}</x-ui.badge>
                        @endif
                    </div>
                    <dl class="mt-3 grid flex-1 grid-cols-2 gap-x-4 gap-y-3">
                        @foreach ($card['figures'] as $f)
                            <div>
                                <dt class="text-[13px] text-ink-muted">{{ $f->label }}</dt>
                                <dd class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                    <span @class(['font-bold leading-tight ng-tabular', 'text-lg' => $f->figure->isMoney(), 'text-xl' => ! $f->figure->isMoney()])>{{ $f->value }}</span>
                                    @if ($f->delta !== null)
                                        <x-ui.delta :delta="$f->delta" />
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                    <form method="POST" action="{{ route('branch.switch') }}" class="mt-4">
                        @csrf
                        <input type="hidden" name="branch" value="{{ $card['id'] }}">
                        <button type="submit" class="ng-press inline-flex h-11 w-full items-center justify-center gap-2 rounded-sm border border-line-control bg-surface text-sm font-semibold hover:bg-surface-sunken">
                            {{ __('shell::shell.home.branches.open', ['branch' => $card['name']]) }}<x-ui.icon name="arrow-right" :size="18" />
                        </button>
                    </form>
                </section>
            @endforeach
        </div>
        @if ($totals === [])
            <p class="text-xs text-ink-muted">{{ __('shell::shell.home.branches.versus.'.$current->value) }}</p>
        @endif
    </div>
</div>
