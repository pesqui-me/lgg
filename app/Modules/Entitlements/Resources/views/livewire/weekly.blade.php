{{--
    Le point de la semaine : les chiffres en tête, puis les clients pas renouvelés et ce qu'ils ont
    répondu, les gestes de l'équipe, les motifs et les pauses. En « Toutes les succursales », le
    total et une carte par succursale.
--}}
@php
    $w = fn (string $key, array $replace = []): string => preg_replace('/(?<=\p{L})\.\.(?!\.)/u', '.', __('entitlements::entitlements.weekly.'.$key, $replace)) ?? '';
    $wc = fn (string $key, int $count, array $replace = []): string => preg_replace('/(?<=\p{L})\.\.(?!\.)/u', '.', trans_choice('entitlements::entitlements.weekly.'.$key, $count, ['count' => $count, ...$replace])) ?? '';
    $nav = 'ng-press inline-flex size-11 shrink-0 items-center justify-center rounded-sm border border-line-control bg-surface';
    $section = 'rounded-md border border-line bg-surface';
    $h2 = 'text-[17px] font-extrabold';
    $more = 'ng-press inline-flex min-h-11 w-full items-center justify-center gap-1.5 border-t border-line text-sm font-semibold text-ink-muted hover:bg-surface-sunken hover:text-ink';
@endphp
<div class="grid gap-5">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            @if ($canAll && ! $all)
                <a href="{{ $allHref }}" wire:navigate class="ng-press -ml-2 mb-2 inline-flex h-9 items-center gap-1 rounded-sm px-2 text-sm font-semibold text-ink-muted hover:bg-surface-sunken hover:text-ink">
                    <x-ui.icon name="chevron-left" :size="16" />{{ $w('all_branches') }}
                </a>
            @endif
            <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ $w('title') }}</h1>
            <p class="mt-1 max-w-[70ch] text-ink-muted">{{ $all ? $w('intro_all') : $w('intro', ['branch' => $branchName ?? '']) }}</p>
        </div>
        <a href="{{ route('entitlements.renewals') }}" wire:navigate class="ng-press inline-flex min-h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-sm font-semibold hover:bg-surface-sunken">
            <x-ui.icon name="calendar-clock" :size="18" />{{ $w('renewals') }}
        </a>
    </div>

    @if ($empty)
        <p class="rounded-md border border-dashed border-line-control bg-surface px-4 py-4 text-[15px] text-ink-muted">{{ $w('no_branch') }}</p>
    @else
        {{-- La semaine : précédente, celle-ci, suivante (jusqu'à la dernière semaine finie). --}}
        <nav aria-label="{{ $w('weeks') }}" class="flex items-center gap-2 sm:gap-3">
            @if ($prev !== null)
                <a href="{{ $weekHref($prev) }}" wire:navigate class="{{ $nav }} hover:bg-surface-sunken" aria-label="{{ $w('prev') }}" title="{{ $w('prev') }}"><x-ui.icon name="chevron-left" :size="20" /></a>
            @else
                <span class="{{ $nav }} opacity-40" aria-hidden="true"><x-ui.icon name="chevron-left" :size="20" /></span>
            @endif
            <div class="min-w-0 flex-1 text-center sm:flex-none sm:px-2 sm:text-left">
                <p class="text-[19px] font-extrabold leading-tight">{{ $w('week', ['period' => $period]) }}</p>
                <p class="text-[13px] text-ink-muted">{{ $isLast ? $w('last_week') : $w('past_week') }}</p>
            </div>
            @if ($next !== null)
                <a href="{{ $weekHref($next) }}" wire:navigate class="{{ $nav }} hover:bg-surface-sunken" aria-label="{{ $w('next') }}" title="{{ $w('next') }}"><x-ui.icon name="chevron-right" :size="20" /></a>
            @else
                <span class="{{ $nav }} opacity-40" aria-hidden="true"><x-ui.icon name="chevron-right" :size="20" /></span>
            @endif
        </nav>

        {{-- Les quatre chiffres de la semaine. --}}
        <section aria-label="{{ $w('figures') }}" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="{{ $section }} px-4 py-3.5">
                <p class="text-[13px] font-bold text-ink-muted">{{ $w('tiles.renewed') }}</p>
                <p class="mt-1.5 flex items-baseline gap-1.5">
                    <span class="text-[34px] font-extrabold leading-none ng-condensed ng-tabular">{{ $totals['renewed'] }}</span>
                    @if ($totals['due'] > 0)<span class="text-sm text-ink-muted">{{ $w('tiles.of', ['due' => $totals['due']]) }}</span>@endif
                </p>
                @if ($totals['due'] > 0)
                    <div role="meter" aria-label="{{ $w('tiles.rate') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $totals['rate'] }}" aria-valuetext="{{ $totals['rate'] }} %" class="mt-2.5 h-2 overflow-hidden rounded-full bg-surface-sunken">
                        <div class="h-full rounded-full bg-success" style="width: {{ $totals['rate'] }}%"></div>
                    </div>
                    <p class="mt-1.5 text-[13px] text-ink-muted">{{ $w('tiles.rate_line', ['rate' => $totals['rate']]) }}</p>
                @else
                    <p class="mt-1.5 text-[13px] text-ink-muted">{{ $w('tiles.no_end') }}</p>
                @endif
            </div>
            <div class="{{ $section }} px-4 py-3.5">
                <p class="text-[13px] font-bold text-ink-muted">{{ $w('tiles.lost') }}</p>
                <p class="mt-1.5 text-[34px] font-extrabold leading-none ng-condensed ng-tabular">{{ $totals['lost'] }}</p>
                <p @class(['mt-1.5 text-[13px]', 'font-semibold text-warning' => $totals['unanswered'] > 0, 'text-ink-muted' => $totals['unanswered'] === 0])>
                    {{ $totals['lost'] === 0 ? $w('tiles.lost_none') : $wc('tiles.unanswered', $totals['unanswered']) }}
                </p>
            </div>
            <div class="{{ $section }} px-4 py-3.5">
                <p class="text-[13px] font-bold text-ink-muted">{{ $w('tiles.paused') }}</p>
                <p class="mt-1.5 text-[34px] font-extrabold leading-none ng-condensed ng-tabular">{{ $totals['paused'] }}</p>
                <p class="mt-1.5 text-[13px] text-ink-muted">{{ $totals['medical'] > 0 ? $wc('tiles.medical', $totals['medical']) : $w('tiles.paused_hint') }}</p>
            </div>
            <div class="{{ $section }} px-4 py-3.5">
                <p class="text-[13px] font-bold text-ink-muted">{{ $w('tiles.gestures') }}</p>
                <p class="mt-1.5 text-[34px] font-extrabold leading-none ng-condensed ng-tabular">{{ $totals['gestures'] }}</p>
                <p class="mt-1.5 text-[13px] text-ink-muted">{{ $w('tiles.gestures_hint') }}</p>
            </div>
        </section>

        @if ($all)
            {{-- Une carte par succursale, pour ouvrir son point. --}}
            <section aria-labelledby="branches-title" class="grid gap-3">
                <h2 id="branches-title" class="{{ $h2 }}">{{ $w('branches') }}</h2>
                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($table as $b)
                        <a href="{{ $b['href'] }}" wire:navigate wire:key="branch-{{ $loop->index }}" class="ng-press flex flex-col rounded-md border border-line bg-surface p-4 hover:border-ink">
                            <span class="flex items-start justify-between gap-3">
                                <span class="text-[19px] font-extrabold leading-tight ng-condensed">{{ $b['name'] }}</span>
                                <x-ui.icon name="arrow-right" :size="18" class="mt-1 shrink-0 text-ink-muted" />
                            </span>
                            <span class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2.5 text-sm">
                                <span><span class="block text-[13px] text-ink-muted">{{ $w('tiles.renewed') }}</span><span class="font-extrabold ng-tabular">{{ $b['due'] === 0 ? '0' : $w('table.renewed', ['renewed' => $b['renewed'], 'due' => $b['due'], 'rate' => $b['rate']]) }}</span></span>
                                <span><span class="block text-[13px] text-ink-muted">{{ $w('tiles.lost') }}</span><span class="font-extrabold ng-tabular">{{ $b['lost'] }}</span></span>
                                <span><span class="block text-[13px] text-ink-muted">{{ $w('tiles.paused') }}</span><span class="font-extrabold ng-tabular">{{ $b['paused'] }}</span></span>
                                <span><span class="block text-[13px] text-ink-muted">{{ $w('tiles.gestures') }}</span><span class="font-extrabold ng-tabular">{{ $b['gestures'] }}</span></span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="grid min-w-0 gap-5">
                @if (! $all)
                    {{-- Les clients pas renouvelés à ce jour, et ce qu'ils ont répondu. --}}
                    <section aria-labelledby="lost-title" class="{{ $section }}" x-data="{ more: false }">
                        <header class="px-4 pt-4 sm:px-5">
                            <h2 id="lost-title" class="{{ $h2 }}">{{ $w('lost.title') }}</h2>
                            <p class="mt-0.5 text-[13px] text-ink-muted">{{ $w('lost.hint') }}</p>
                        </header>
                        @if ($lost === [])
                            <p class="px-4 pb-4 pt-3 text-[15px] text-ink-muted sm:px-5">{{ $totals['due'] === 0 ? $w('lost.no_end') : $w('lost.none') }}</p>
                        @else
                            <ul class="mt-3 divide-y divide-line border-t border-line">
                                @foreach ($lost as $row)
                                    <li wire:key="lost-{{ $loop->index }}" @if ($loop->index >= \App\Modules\Entitlements\Livewire\WeeklyReport::SHOWN) x-show="more" x-cloak @endif class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 sm:px-5">
                                        @include('entitlements::livewire.partials.renewal-avatar', ['row' => $row, 'muted' => true])
                                        <div class="min-w-0 flex-[1_1_12rem]">
                                            <a href="{{ $row['client'] }}" wire:navigate class="font-extrabold hover:underline">{{ $row['name'] }}</a>
                                            <p class="text-sm text-ink-muted">{{ $row['offer'] }} · {{ $w('lost.ended', ['date' => $row['ended']]) }}</p>
                                        </div>
                                        <div class="flex min-w-0 flex-[1_1_12rem] max-sm:pl-[60px] sm:justify-end">
                                            @if ($row['answer'] !== null)
                                                <x-ui.badge :tone="$row['tone']" class="min-h-7 text-[13px]">{{ $row['answer'] }}</x-ui.badge>
                                            @else
                                                <span class="inline-flex min-h-7 items-center gap-1.5 text-[13px] font-semibold text-warning"><x-ui.icon name="circle-alert" :size="15" />{{ $w('lost.no_answer') }}</span>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                            @if (count($lost) > \App\Modules\Entitlements\Livewire\WeeklyReport::SHOWN)
                                <button type="button" x-show="! more" x-on:click="more = true" class="{{ $more }}">
                                    {{ $wc('show_more', count($lost) - \App\Modules\Entitlements\Livewire\WeeklyReport::SHOWN) }}<x-ui.icon name="chevron-down" :size="16" />
                                </button>
                            @endif
                        @endif
                    </section>
                @endif

                {{-- Les gestes de l'équipe : jours offerts, blocages, annulations, séances rendues, fermetures. --}}
                <section aria-labelledby="gestures-title" class="{{ $section }}" x-data="{ more: false }">
                    <header class="px-4 pt-4 sm:px-5">
                        <h2 id="gestures-title" class="{{ $h2 }}">{{ $w('gestures.title') }}</h2>
                        <p class="mt-0.5 text-[13px] text-ink-muted">{{ $w('gestures.hint') }}</p>
                    </header>
                    @if ($gestures === [])
                        <p class="px-4 pb-4 pt-3 text-[15px] text-ink-muted sm:px-5">{{ $w('gestures.none') }}</p>
                    @else
                        <ul class="mt-3 divide-y divide-line border-t border-line">
                            @foreach ($gestures as $g)
                                <li wire:key="gesture-{{ $loop->index }}" @if ($loop->index >= \App\Modules\Entitlements\Livewire\WeeklyReport::SHOWN) x-show="more" x-cloak @endif class="flex items-start gap-3 px-4 py-3 sm:px-5">
                                    <span @class([
                                        'mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-full',
                                        'bg-brand-soft text-brand-ink' => $g['type'] === 'gift',
                                        'bg-danger-soft text-danger' => in_array($g['type'], ['block', 'cancel'], true),
                                        'bg-surface-sunken text-ink' => in_array($g['type'], ['session', 'closure', 'transfer'], true),
                                    ]) aria-hidden="true"><x-ui.icon :name="$g['icon']" :size="17" /></span>
                                    <div class="min-w-0 flex-1">
                                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            @if ($g['client'] !== null)
                                                <a href="{{ $g['client'] }}" wire:navigate class="font-bold hover:underline">{{ $g['title'] }}</a>
                                            @else
                                                <span class="font-bold">{{ $g['title'] }}</span>
                                            @endif
                                            @if ($g['branch'] !== null)<x-ui.badge>{{ $g['branch'] }}</x-ui.badge>@endif
                                        </p>
                                        @if ($g['meta'] !== '')<p class="text-sm text-ink-muted">{{ $g['meta'] }}</p>@endif
                                        <p class="text-[13px] text-ink-muted">{{ $g['by'] }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if (count($gestures) > \App\Modules\Entitlements\Livewire\WeeklyReport::SHOWN)
                            <button type="button" x-show="! more" x-on:click="more = true" class="{{ $more }}">
                                {{ $wc('show_more', count($gestures) - \App\Modules\Entitlements\Livewire\WeeklyReport::SHOWN) }}<x-ui.icon name="chevron-down" :size="16" />
                            </button>
                        @endif
                    @endif
                </section>
            </div>

            <aside class="grid min-w-0 gap-4 xl:sticky xl:top-20">
                {{-- Pourquoi : ce qu'ont répondu les clients pas renouvelés, et les motifs de ceux qui partent. --}}
                <section aria-labelledby="why-title" class="{{ $section }} px-[18px] py-4">
                    <h2 id="why-title" class="{{ $h2 }}">{{ $w('why.title') }}</h2>
                    @if ($why['lost'] === 0)
                        <p class="mt-2 text-sm text-ink-muted">{{ $totals['due'] === 0 ? $w('lost.no_end') : $w('why.none') }}</p>
                    @else
                        <ul class="mt-2.5 grid gap-1.5 text-sm">
                            @foreach ($why['answers'] as $a)
                                <li class="flex items-baseline justify-between gap-3">
                                    <span class="flex items-center gap-2">
                                        <span @class(['size-2.5 shrink-0 rounded-full', 'bg-success' => $a['key'] === 'will_renew', 'bg-warning' => $a['key'] === 'call_back', 'bg-ink-muted' => $a['key'] === 'not_renewing', 'border-2 border-warning' => $a['key'] === 'none']) aria-hidden="true"></span>
                                        {{ $w('why.answers.'.$a['key']) }}
                                    </span>
                                    <span class="font-extrabold ng-tabular">{{ $a['count'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <h3 class="mt-4 mb-2 text-[13px] font-extrabold text-ink-muted">{{ $w('why.reasons') }}</h3>
                        @if ($why['reasons'] === [])
                            <p class="text-sm text-ink-muted">{{ $w('why.reasons_none') }}</p>
                        @else
                            <ul class="grid gap-2">
                                @foreach ($why['reasons'] as $reason)
                                    <li class="grid grid-cols-[7rem_minmax(0,1fr)_1.5rem] items-center gap-2 text-sm">
                                        <span class="truncate">{{ $reason['label'] }}</span>
                                        <span class="h-2.5 rounded-r-xs bg-surface-sunken"><span class="block h-full rounded-r-xs bg-ink-muted" style="width: {{ $reason['width'] }}%"></span></span>
                                        <span class="text-right font-extrabold ng-tabular">{{ $reason['count'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                    <p class="mt-3.5 text-[13px] text-ink-muted">{{ $w('why.hint') }}</p>
                </section>

                @if (! $all)
                    {{-- Les clients en pause un jour au moins de la semaine. --}}
                    <section aria-labelledby="pauses-title" class="{{ $section }} py-4" x-data="{ more: false }">
                        <h2 id="pauses-title" class="{{ $h2 }} px-[18px]">{{ $w('pauses.title') }}</h2>
                        @if ($pauses === [])
                            <p class="mt-2 px-[18px] text-sm text-ink-muted">{{ $w('pauses.none') }}</p>
                        @else
                            <ul class="mt-2 grid">
                                @foreach ($pauses as $p)
                                    <li wire:key="pause-{{ $loop->index }}" @if ($loop->index >= \App\Modules\Entitlements\Livewire\WeeklyReport::SHOWN) x-show="more" x-cloak @endif class="px-[18px] py-2">
                                        <a href="{{ $p['client'] }}" wire:navigate class="text-[15px] font-bold hover:underline">{{ $p['name'] }}</a>
                                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-ink-muted">
                                            <span>{{ $p['reason'] === null ? ucfirst($p['dates']) : ucfirst($p['dates']).' · '.$p['reason'] }}</span>
                                            @if ($p['medical'])
                                                <x-ui.badge tone="info"><x-ui.icon name="heart-pulse" :size="13" />{{ $w('pauses.medical') }}</x-ui.badge>
                                            @endif
                                        </p>
                                    </li>
                                @endforeach
                            </ul>
                            @if (count($pauses) > \App\Modules\Entitlements\Livewire\WeeklyReport::SHOWN)
                                <button type="button" x-show="! more" x-on:click="more = true" class="{{ $more }} mt-2 -mb-4 rounded-b-md">
                                    {{ $wc('show_more', count($pauses) - \App\Modules\Entitlements\Livewire\WeeklyReport::SHOWN) }}<x-ui.icon name="chevron-down" :size="16" />
                                </button>
                            @endif
                        @endif
                    </section>
                @endif
            </aside>
        </div>
    @endif
</div>
