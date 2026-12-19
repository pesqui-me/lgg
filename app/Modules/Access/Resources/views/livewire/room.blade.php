{{-- Accès › En salle : les compteurs du jour, qui est en salle (avec « Sortie »), et le journal des
     passages, refus compris. Se redessine seule toutes les 30 secondes et après chaque scan. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('access::access.'.$key, $replace);
    $hours = fn (int $minutes): string => $minutes % 60 === 0
        ? $t('duration.whole_hours', ['h' => intdiv($minutes, 60)])
        : $t('duration.hours', ['h' => intdiv($minutes, 60), 'm' => str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT)]);
    $badge = fn (string $kind): string => match ($kind) {
        'in' => 'bg-success-soft text-success',
        'let_in' => 'bg-warning-soft text-warning',
        'out' => 'bg-surface-sunken text-ink',
        default => 'bg-danger-soft text-danger',
    };
    $chip = 'ng-press inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-sm border px-3 py-1.5 text-sm font-bold';
@endphp
<div class="grid grid-cols-1 gap-5" wire:poll.30s>
    <header class="flex flex-wrap items-center gap-x-5 gap-y-3">
        <div class="min-w-0">
            <h1 class="text-[34px] font-extrabold leading-none tracking-tight ng-condensed">{{ $t('room.title') }}</h1>
            @if ($counts !== null)
                <p class="mt-1 text-[13px] text-ink-muted">{{ $exitOnRescan ? $t('room.rule_on') : $t('room.rule_off') }} {{ $t('room.auto') }}</p>
            @endif
        </div>
        @if (count($branches) > 1)
            <div role="group" aria-label="{{ $t('room.branch') }}" class="flex flex-wrap gap-1 rounded-sm bg-surface-sunken p-1">
                @foreach ($branches as $id => $name)
                    <button type="button" wire:key="branch-{{ $id }}" wire:click="showBranch({{ $id }})" aria-pressed="{{ $branchId === $id ? 'true' : 'false' }}"
                            @class(['ng-press h-9 rounded-xs px-3 text-sm font-bold', 'bg-surface shadow-sm' => $branchId === $id, 'text-ink-muted hover:text-ink' => $branchId !== $id])>{{ $name }}</button>
                @endforeach
            </div>
        @endif
        @if ($canConfigure)
            <a href="{{ route('settings.access') }}" wire:navigate class="ml-auto inline-flex min-h-10 items-center gap-1.5 rounded-sm px-2 text-[13px] font-bold text-brand-ink hover:bg-surface-sunken">
                <x-ui.icon name="sliders-horizontal" :size="16" />{{ $t('room.settings') }}
            </a>
        @endif
    </header>

    @if ($notice !== '')
        <p role="status" wire:key="notice-{{ md5($notice) }}" class="flex items-center gap-2 rounded-sm border border-success/30 bg-success-soft px-4 py-3 text-[15px] font-semibold text-success">
            <x-ui.icon name="circle-check" :size="18" />{{ $notice }}
        </p>
    @endif
    @if ($error !== '')
        <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
            <x-ui.icon name="circle-alert" :size="18" />{{ $error }}
        </p>
    @endif

    @if ($counts === null)
        <p class="rounded-md border border-line bg-surface p-6 text-ink-muted">{{ $t('room.no_branch') }}</p>
    @else
        <section aria-label="{{ $t('room.inside') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="rounded-md border border-ink bg-ink p-4 text-ink-inverse sm:p-5">
                <p class="text-[13px] font-bold uppercase tracking-wide opacity-80">{{ $t('room.inside') }}</p>
                <p class="mt-1 text-[44px] font-extrabold leading-none ng-condensed ng-tabular">{{ $counts['inside'] }}</p>
                @if ($capacity > 0)
                    <p class="mt-1 text-[13px] opacity-80">{{ $t('room.capacity', ['count' => $capacity]) }}</p>
                @endif
            </div>
            <div class="rounded-md border border-line bg-surface p-4 sm:p-5">
                <p class="text-[13px] font-bold uppercase tracking-wide text-ink-muted">{{ $t('room.entries_today') }}</p>
                <p class="mt-1 text-[44px] font-extrabold leading-none ng-condensed ng-tabular">{{ $counts['in'] }}</p>
                <p class="mt-1 text-[13px] text-ink-muted">{{ trans_choice('access::access.room.exits_today', $counts['out'], ['count' => $counts['out']]) }}</p>
            </div>
            <div class="rounded-md border border-line bg-surface p-4 sm:p-5">
                <p class="text-[13px] font-bold uppercase tracking-wide text-ink-muted">{{ $t('room.refused_today') }}</p>
                <p @class(['mt-1 text-[44px] font-extrabold leading-none ng-condensed ng-tabular', 'text-danger' => $counts['refused'] + $counts['unknown'] > 0])>{{ $counts['refused'] + $counts['unknown'] }}</p>
                <p class="mt-1 flex flex-wrap items-center gap-x-2 text-[13px] text-ink-muted">
                    @if ($counts['unknown'] > 0)
                        <span>{{ trans_choice('access::access.room.unknown_today', $counts['unknown'], ['count' => $counts['unknown']]) }}</span>
                    @endif
                    @if ($counts['refused'] + $counts['unknown'] > 0)
                        <button type="button" wire:click="narrow('refused')" class="font-bold text-brand-ink hover:underline">{{ $t('room.see_refused') }}</button>
                    @endif
                </p>
            </div>
        </section>

        @if ($affluence !== null)
            @php
                $peak = max(1, ...array_map(fn (array $h): float => max((float) ($h['today'] ?? 0), $h['usual']), $affluence['hours']));
                $weekday = \Carbon\CarbonImmutable::now()->settings(['locale' => app()->getLocale()])->isoFormat('dddd');
            @endphp
            <section aria-labelledby="room-affluence" class="grid grid-cols-1 gap-3 lg:grid-cols-[minmax(0,1fr)_320px]">
                <div class="rounded-md border border-line bg-surface p-4 sm:p-5">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                        <h2 id="room-affluence" class="text-[19px] font-extrabold">{{ $t('room.affluence') }}</h2>
                        <p class="text-[13px] text-ink-muted">{{ $t('room.affluence_line', ['today' => $affluence['today'], 'day' => $weekday, 'usual' => $affluence['usual']]) }}</p>
                    </div>
                    <div class="mt-4 flex h-[140px] items-end gap-1" role="img" aria-label="{{ $t('room.affluence_aria', ['today' => $affluence['today'], 'usual' => $affluence['usual']]) }}">
                        @foreach ($affluence['hours'] as $h)
                            <div class="group relative flex h-full min-w-0 flex-1 flex-col justify-end" title="{{ $t('room.affluence_tip', ['h' => $h['h'], 'today' => $h['today'] ?? '–', 'usual' => $h['usual']]) }}">
                                <div class="absolute inset-x-0 bottom-0 rounded-t-[3px] bg-surface-sunken" style="height: {{ round($h['usual'] / $peak * 100) }}%"></div>
                                @if ($h['today'] !== null)
                                    <div class="relative mx-[22%] rounded-t-[3px] bg-brand" style="height: {{ round($h['today'] / $peak * 100) }}%"></div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-1 flex gap-1 text-[11px] text-ink-muted ng-tabular" aria-hidden="true">
                        @foreach ($affluence['hours'] as $h)
                            <span class="min-w-0 flex-1 text-center">{{ $h['h'] % 3 === 0 ? $t('room.hour', ['h' => $h['h']]) : '' }}</span>
                        @endforeach
                    </div>
                    <p class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] text-ink-muted">
                        <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-[2px] bg-brand"></span>{{ $t('room.legend_today') }}</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-[2px] bg-surface-sunken ring-1 ring-line"></span>{{ $t('room.legend_usual', ['day' => $weekday]) }}</span>
                        @if ($affluence['busiest'] !== null)
                            <span>{{ $t('room.busiest', ['h' => $affluence['busiest']]) }}</span>
                        @endif
                    </p>
                </div>
                @if ($absent !== null)
                    <a href="{{ route('entitlements.renewals', ['liste' => 'absents']) }}" wire:navigate
                       @class(['ng-press flex flex-col justify-between gap-3 rounded-md border p-4 sm:p-5', 'border-warning/50 bg-warning-soft' => $absent > 0, 'border-line bg-surface' => $absent === 0])>
                        <div>
                            <p class="text-[13px] font-bold uppercase tracking-wide text-ink-muted">{{ $t('room.absent_title') }}</p>
                            <p @class(['mt-1 text-[44px] font-extrabold leading-none ng-condensed ng-tabular', 'text-warning' => $absent > 0])>{{ $absent }}</p>
                            <p class="mt-1 text-[13px] text-ink-muted">{{ $t('room.absent_hint') }}</p>
                        </div>
                        @if ($absent > 0)
                            <span class="inline-flex items-center gap-1.5 text-[14px] font-bold text-brand-ink">{{ $t('room.absent_call') }}<x-ui.icon name="arrow-right" :size="16" /></span>
                        @endif
                    </a>
                @endif
            </section>
        @endif

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_18rem]">
            <section class="grid grid-cols-1 gap-3 rounded-md border border-line bg-surface p-3 sm:p-4">
                <div class="flex flex-wrap items-center gap-2">
                    <div role="tablist" aria-label="{{ $t('room.title') }}" class="flex gap-1 rounded-sm bg-surface-sunken p-1">
                        @foreach (['room' => count($inside), 'log' => null, 'team' => null] as $key => $n)
                            <button type="button" role="tab" wire:click="show('{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                                    @class(['ng-press inline-flex h-9 items-center gap-2 rounded-xs px-3 text-sm font-bold', 'bg-surface shadow-sm' => $tab === $key, 'text-ink-muted hover:text-ink' => $tab !== $key])>
                                {{ $t('room.tabs.'.$key) }}
                                @if ($n !== null)
                                    <span class="rounded-full bg-ink px-2 text-[12px] leading-5 text-ink-inverse ng-tabular">{{ $counts['inside'] }}</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                    <label class="relative ml-auto min-w-[14rem] flex-1 sm:max-w-xs">
                        <span class="sr-only">{{ $t('room.search') }}</span>
                        <x-ui.icon name="search" :size="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-muted" />
                        <input type="search" wire:model.live.debounce.250ms="search" placeholder="{{ $t('room.search') }}"
                               class="h-10 w-full rounded-sm border border-line-control bg-surface pl-9 pr-3 text-[15px] focus:border-ink focus:outline-none">
                    </label>
                </div>

                @if ($tab === 'room')
                    @if ($inside === [])
                        <p class="px-2 py-8 text-center text-ink-muted">{{ trim($search) === '' ? $t('room.empty') : $t('room.no_match') }}</p>
                    @else
                        <ul class="grid grid-cols-1 gap-2 [grid-template-columns:repeat(auto-fill,minmax(min(100%,17rem),1fr))]">
                            @foreach ($inside as $p)
                                <li wire:key="in-{{ $p['id'] }}" @class(['flex items-center gap-3 rounded-sm border p-2.5', 'border-line bg-surface' => $p['kind'] !== 'let_in', 'border-warning/40 bg-warning-soft' => $p['kind'] === 'let_in'])>
                                    @if ($p['photo'] !== null)
                                        <img src="{{ $p['photo'] }}" alt="" class="size-11 shrink-0 rounded-xs object-cover">
                                    @else
                                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xs bg-surface-sunken text-[15px] font-black ng-condensed" aria-hidden="true">{{ $p['initials'] }}</span>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        @if ($p['url'] !== null)
                                            <a href="{{ $p['url'] }}" wire:navigate class="block truncate text-[15px] font-bold hover:underline">{{ $p['name'] }}</a>
                                        @else
                                            <p class="truncate text-[15px] font-bold">{{ $p['name'] }}</p>
                                        @endif
                                        <p class="truncate text-[13px] text-ink-muted ng-tabular">{{ $t('room.since', ['time' => $p['time'], 'duration' => $p['duration']]) }}</p>
                                        @if ($p['kind'] === 'let_in')
                                            <p class="mt-0.5 truncate text-[12px] font-bold text-warning">{{ $t('kinds.let_in') }} · {{ $p['detail'] }}</p>
                                        @endif
                                    </div>
                                    @if ($canExit)
                                        <button type="button" wire:click="leave('{{ $p['id'] }}')" wire:loading.attr="disabled" wire:target="leave('{{ $p['id'] }}')"
                                                aria-label="{{ $t('room.leave_label', ['name' => $p['name']]) }}"
                                                class="ng-press inline-flex h-10 shrink-0 items-center gap-1.5 rounded-sm border border-line-control px-3 text-sm font-bold hover:border-ink disabled:opacity-60">
                                            <x-ui.icon name="log-out" :size="16" />{{ $t('room.leave') }}
                                        </button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <p class="px-1 text-[13px] text-ink-muted">{{ $t('room.stay_hint', ['duration' => $hours($stay)]) }}</p>
                @elseif ($tab === 'team')
                    <p class="px-1 text-[13px] text-ink-muted">{{ $t('team.hint') }}</p>
                    @if ($team === [])
                        <p class="px-2 py-8 text-center text-ink-muted">{{ $t('team.empty') }}</p>
                    @else
                        <ul class="grid gap-2" aria-label="{{ $t('room.tabs.team') }}">
                            @foreach ($team as $m)
                                <li wire:key="team-{{ $m['id'] }}" class="flex items-center gap-3 rounded-sm border border-line p-3">
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-sm bg-surface-sunken text-sm font-extrabold" aria-hidden="true">{{ $m['initials'] }}</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-[15px] font-bold">{{ $m['name'] }}</p>
                                        <p class="text-[13px] text-ink-muted">{{ $m['line'] }}</p>
                                    </div>
                                    <span @class(['shrink-0 rounded-full px-2.5 py-1 text-[12px] font-bold', 'bg-success-soft text-success' => $m['here'], 'bg-surface-sunken text-ink-muted' => ! $m['here']])>{{ $m['here'] ? $t('team.here') : $t('team.gone') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @else
                    <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ $t('room.tabs.log') }}">
                        @foreach (['all', 'in', 'out', 'refused', 'let_in', 'lent', 'offline'] as $f)
                            <button type="button" wire:click="narrow('{{ $f }}')" aria-pressed="{{ $filter === $f ? 'true' : 'false' }}"
                                    @class([$chip, 'border-ink bg-ink text-ink-inverse' => $filter === $f, 'border-line-control bg-surface hover:border-ink' => $filter !== $f])>
                                {{ $t('log.filters.'.$f) }}
                                @if ($f === 'let_in' && $pending > 0)
                                    <span @class(['rounded-full px-1.5 text-[12px] leading-5 ng-tabular', 'bg-warning text-ink-inverse' => $filter !== $f, 'bg-surface text-ink' => $filter === $f])>{{ $pending }}</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                    @if ($filter === 'let_in')
                        <p class="px-1 text-[13px] text-ink-muted">{{ $t('log.let_in_hint') }}</p>
                    @endif
                    @if ($log === [])
                        <p class="px-2 py-8 text-center text-ink-muted">{{ trim($search) !== '' ? $t('room.no_match') : ($filter === 'let_in' ? $t('log.let_in_empty') : ($filter === 'lent' ? $t('log.lent_empty') : ($filter === 'offline' ? $t('log.offline_empty') : $t('log.empty')))) }}</p>
                    @else
                        <ul class="grid grid-cols-1 divide-y divide-line">
                            @foreach ($log as $l)
                                <li wire:key="log-{{ $l['id'] }}" @class(['flex items-center gap-3 px-1 py-2.5', 'opacity-60' => $l['cancelled']])>
                                    <span @class(['shrink-0 text-[14px] font-bold ng-tabular', 'w-12' => $filter !== 'let_in', 'w-24' => $filter === 'let_in'])>{{ $filter === 'let_in' ? $l['day'].' '.$l['time'] : $l['time'] }}</span>
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-xs bg-surface-sunken text-[13px] font-black ng-condensed" aria-hidden="true">{{ $l['initials'] }}</span>
                                    <div class="min-w-0 flex-1">
                                        <p @class(['flex min-w-0 items-center gap-2 text-[15px] font-bold', 'line-through' => $l['cancelled']])><span class="truncate">{{ $l['name'] }}</span>@if ($l['off_hours'])<span class="shrink-0 rounded-full bg-warning-soft px-2 py-0.5 text-[11px] font-bold text-warning no-underline">{{ $t('log.off_hours') }}</span>@endif @if ($l['lent'])<span class="shrink-0 rounded-full bg-danger-soft px-2 py-0.5 text-[11px] font-bold text-danger no-underline">{{ $t('log.lent') }}</span>@endif @if ($l['offline'])<span @class(['shrink-0 rounded-full px-2 py-0.5 text-[11px] font-bold no-underline', 'bg-danger-soft text-danger' => $l['check'], 'bg-surface-sunken text-ink-muted' => ! $l['check']])>{{ $l['check'] ? $t('log.offline_check_tag') : $t('log.offline') }}</span>@endif</p>
                                        @if ($l['detail'] !== '')
                                            <p class="truncate text-[13px] text-ink-muted">{{ $l['detail'] }}</p>
                                        @endif
                                    </div>
                                    <span @class(['inline-flex h-7 shrink-0 items-center rounded-full px-2.5 text-[12px] font-bold', $badge($l['kind'])])>{{ $l['cancelled'] ? $t('log.cancelled') : $t('kinds.'.$l['kind']) }}</span>
                                    <span class="hidden w-20 shrink-0 text-right text-[12px] text-ink-muted sm:block">{{ $l['source'] }}</span>
                                    @if ($canExit && $l['kind'] === 'out' && ! $l['cancelled'])
                                        <button type="button" wire:click="undoExit('{{ $l['id'] }}')" class="shrink-0 rounded-sm px-2 py-1 text-[13px] font-bold text-brand-ink hover:bg-surface-sunken">{{ $t('log.undo_exit') }}</button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </section>

            <aside class="grid grid-cols-1 gap-3">
                <div class="rounded-md border border-line bg-surface p-4">
                    <p class="text-[13px] font-bold uppercase tracking-wide text-ink-muted">{{ $t('room.last') }}</p>
                    @if ($last === null)
                        <p class="mt-2 text-[14px] text-ink-muted">{{ $t('room.none_yet') }}</p>
                    @else
                        <div class="mt-2 flex items-center gap-3">
                            @if ($last['photo'] !== null)
                                <img src="{{ $last['photo'] }}" alt="" class="size-14 shrink-0 rounded-sm object-cover">
                            @else
                                <span class="flex size-14 shrink-0 items-center justify-center rounded-sm bg-surface-sunken text-xl font-black ng-condensed" aria-hidden="true">{{ $last['initials'] }}</span>
                            @endif
                            <div class="min-w-0">
                                <p class="truncate text-[15px] font-bold">{{ $last['name'] }}</p>
                                <p class="text-[13px] text-ink-muted ng-tabular">{{ $last['time'] }} · {{ $last['source'] }}</p>
                                <span @class(['mt-1 inline-flex h-6 items-center rounded-full px-2 text-[12px] font-bold', $badge($last['kind'])])>{{ $t('kinds.'.$last['kind']) }}</span>
                            </div>
                        </div>
                    @endif
                </div>
            </aside>
        </div>
    @endif
</div>
