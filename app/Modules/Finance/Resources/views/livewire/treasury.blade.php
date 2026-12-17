{{-- Trésorerie › Comptes : à gauche les comptes par salle puis communs avec leur solde, à droite le
     journal du compte choisi (solde après chaque ligne). « À ranger » attend la direction. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('finance::finance.'.$key, $replace);
    $abs = fn ($m): string => ($m->isNegative() ? $m->negate() : $m)->format($locale);
@endphp
<div class="grid grid-cols-1 gap-6">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
        <div class="grid max-w-[62ch] gap-1">
            <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ $t('title') }}</h1>
            <p class="text-ink-muted">{{ $branchName !== null ? $t('intro_branch', ['branch' => $branchName]) : $t('intro') }}</p>
        </div>
        @if ($groups !== [])
            <div class="grid justify-items-start gap-0.5 sm:justify-items-end">
                <span class="text-[13px] font-semibold text-ink-muted">{{ $t('total') }}</span>
                <span class="text-[28px] font-extrabold leading-none tabular-nums">{{ $total->format($locale) }}</span>
            </div>
        @endif
    </header>
    @include('finance::partials.tabs', ['current' => 'finance.index'])

    <livewire:finance.approvals />

    @if ($notice !== '')
        <div wire:key="notice-{{ md5($notice.microtime()) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 2600)" x-show="show" x-transition.opacity.duration.300ms
             class="pointer-events-none fixed inset-x-0 bottom-6 z-50 flex justify-center px-4">
            <p role="status" class="flex items-center gap-2 rounded-sm bg-ink px-4 py-3 text-[15px] font-semibold text-ink-inverse shadow-lg">
                <x-ui.icon name="check" :size="18" :stroke="2" class="shrink-0" />{{ $notice }}
            </p>
        </div>
    @endif

    @if ($transit !== [])
        <section aria-labelledby="transit-title" class="grid gap-2 rounded-md border border-warning/40 bg-warning-soft/40 p-4">
            <h2 id="transit-title" class="flex items-center gap-2 text-[17px] font-extrabold"><x-ui.icon name="truck" :size="18" />{{ $t('transit.title') }} <span class="font-semibold text-ink-muted">· {{ count($transit) }}</span></h2>
            <p class="text-[14px] text-ink-muted">{{ $t('transit.hint') }}</p>
            <ul class="grid divide-y divide-line">
                @foreach ($transit as $row)
                    @php $tr = $row['transfer']; $sent = $tr->created_at->setTimezone($zones[$tr->from->branch_id ?? $tr->to->branch_id ?? 0] ?? $tz); @endphp
                    <li wire:key="tr-{{ $tr->public_id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5">
                        <div class="min-w-0 flex-1 basis-full sm:basis-0">
                            <p class="break-words font-bold">{{ $tr->from->title() }}@if ($tr->from->branch_id !== null && $branchName === null)<span class="font-semibold text-ink-muted"> · {{ $branchNames[$tr->from->branch_id] ?? '' }}</span>@endif <x-ui.icon name="arrow-right" :size="14" class="inline" /> {{ $tr->to->title() }}@if ($tr->to->branch_id !== null && $branchName === null)<span class="font-semibold text-ink-muted"> · {{ $branchNames[$tr->to->branch_id] ?? '' }}</span>@endif</p>
                            <p class="text-[13px] text-ink-muted">{{ $t('transit.sent', ['when' => $sent->isoFormat('D MMM, HH:mm'), 'by' => $people[$tr->created_by] ?? '']) }}@if ($tr->note) · {{ $tr->note }}@endif</p>
                        </div>
                        <span class="font-extrabold tabular-nums">{{ $tr->amount()->format($locale) }}</span>
                        @can('finance.move')
                            <div class="flex flex-wrap gap-2">
                                <x-ui.button variant="secondary" wire:click="arrived('{{ $tr->public_id }}')" class="h-10 px-3"><x-ui.icon name="check" :size="16" />{{ $t('transit.arrived') }}</x-ui.button>
                                @if ($row['cancellable'])
                                    <x-ui.button variant="ghost" wire:click="cancelTransfer('{{ $tr->public_id }}')" class="h-10 px-3">{{ $t('transit.cancel') }}</x-ui.button>
                                @endif
                            </div>
                        @endcan
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($groups === [])
        <section class="grid justify-items-center gap-3 rounded-md border border-dashed border-line-control bg-surface px-6 py-12 text-center">
            <span class="flex size-14 items-center justify-center rounded-full bg-surface-sunken text-ink-muted"><x-ui.icon name="vault" :size="28" /></span>
            <h2 class="text-[19px] font-extrabold">{{ $t('empty.title') }}</h2>
            <p class="max-w-[52ch] text-ink-muted">{{ $direction ? $t('empty.direction') : $t('empty.manager') }}</p>
            @if ($direction)
                <x-ui.button :href="route('settings.finance')" wire:navigate><x-ui.icon name="sliders-horizontal" :size="18" />{{ $t('empty.go') }}</x-ui.button>
            @endif
        </section>
    @else
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]">
            <nav aria-label="{{ $t('accounts') }}" class="grid min-w-0 gap-4 rounded-md border border-line bg-surface p-3 sm:p-4">
                @foreach ($groups as $group)
                    <div wire:key="g-{{ $group['key'] }}" class="grid min-w-0 gap-1">
                        <p class="flex items-baseline justify-between gap-2 px-2 text-[12px] font-bold uppercase tracking-wide text-ink-muted">
                            <span>{{ $group['title'] }}</span><span class="tabular-nums normal-case">{{ $group['total']?->format($locale) }}</span>
                        </p>
                        @foreach ($group['accounts'] as $row)
                            @php $a = $row['account']; $on = $current !== null && $current['account']->id === $a->id; @endphp
                            <button type="button" wire:key="a-{{ $a->public_id }}" wire:click="pickAccount('{{ $a->public_id }}')" @if ($on) aria-current="page" @endif
                                    @class(['ng-press flex min-h-12 w-full min-w-0 items-center gap-3 rounded-sm px-2 text-left', 'bg-surface-sunken font-extrabold' => $on, 'font-semibold hover:bg-surface-sunken' => ! $on])>
                                <span @class(['flex size-8 shrink-0 items-center justify-center rounded-full', 'bg-warning-soft text-warning' => $a->unsorted, 'bg-surface-sunken text-ink-muted' => ! $a->unsorted])>
                                    <x-ui.icon :name="$a->unsorted ? 'triangle-alert' : $a->kind->icon()" :size="16" />
                                </span>
                                <span class="min-w-0 flex-1 break-words py-1 text-[15px] leading-tight">{{ $a->title() }}</span>
                                <span @class(['shrink-0 text-[15px] tabular-nums', 'text-danger' => $row['balance']->isNegative()])>{{ $row['balance']->format($locale) }}</span>
                            </button>
                        @endforeach
                    </div>
                @endforeach
                @if ($direction)
                    <a href="{{ route('settings.finance') }}" wire:navigate class="ng-press inline-flex min-h-10 items-center gap-1.5 rounded-sm px-2 text-[14px] font-bold text-brand-ink hover:bg-surface-sunken">
                        <x-ui.icon name="sliders-horizontal" :size="16" />{{ $t('manage_accounts') }}
                    </a>
                @endif
            </nav>

            @if ($current !== null)
                @php $acc = $current['account']; @endphp
                <section aria-labelledby="journal-title" class="grid gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="grid gap-1">
                            <h2 id="journal-title" class="flex items-center gap-2 text-[22px] font-extrabold"><x-ui.icon :name="$acc->unsorted ? 'triangle-alert' : $acc->kind->icon()" :size="20" />{{ $acc->title() }}</h2>
                            <p class="text-[14px] text-ink-muted">{{ $acc->unsorted ? $t('unsorted.hint') : $acc->kind->label().' · '.($acc->branch_id === null ? $t('common') : ($branchNames[$acc->branch_id] ?? '')) }}</p>
                        </div>
                        <div class="grid justify-items-end">
                            <span class="text-[13px] font-semibold text-ink-muted">{{ $t('balance') }}</span>
                            <span @class(['text-[26px] font-extrabold leading-tight tabular-nums', 'text-danger' => $current['balance']->isNegative()])>{{ $current['balance']->format($locale) }}</span>
                        </div>
                    </div>
                    @if ($current['balance']->isNegative() && ! $acc->unsorted)
                        <p role="status" class="flex items-start gap-2 rounded-sm border border-warning/40 bg-warning-soft px-4 py-3 text-[14px] font-semibold text-warning">
                            <x-ui.icon name="triangle-alert" :size="18" class="mt-0.5 shrink-0" />{{ $t('negative') }}
                        </p>
                    @endif
                    @if ($error !== '')
                        <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
                            <x-ui.icon name="circle-alert" :size="18" class="shrink-0" />{{ $error }}
                        </p>
                    @endif

                    @if (($mayMove || $mayCount || $mayRead) && $panel === '')
                        <div class="flex flex-wrap gap-2">
                            @if ($mayMove)
                                <x-ui.button wire:click="openMove" :variant="$acc->kind === \App\Modules\Finance\Enums\AccountKind::Hand ? 'primary' : 'secondary'"><x-ui.icon name="arrow-right-left" :size="18" />{{ $acc->kind === \App\Modules\Finance\Enums\AccountKind::Hand ? $t('move.deposit_open') : $t('move.open') }}</x-ui.button>
                            @endif
                            @if ($mayCount)
                                <x-ui.button variant="secondary" wire:click="openCount"><x-ui.icon name="calculator" :size="18" />{{ $t('count.open') }}</x-ui.button>
                            @endif
                            @if ($mayRead)
                                <x-ui.button variant="secondary" wire:click="openStatement"><x-ui.icon name="clipboard-check" :size="18" />{{ $t('statement.open') }}</x-ui.button>
                            @endif
                        </div>
                    @endif
                    @if ($panel === 'move' && $mayMove)
                        @include('finance::partials.move-panel')
                    @elseif ($panel === 'count' && $mayCount)
                        @include('finance::partials.count-panel')
                    @elseif ($panel === 'statement' && $mayRead)
                        @include('finance::partials.statement-panel')
                    @endif

                    @if ($acc->kind === \App\Modules\Finance\Enums\AccountKind::Hand && $batches !== [])
                        @php $age = $heldAge ?? 0; @endphp
                        <div class="grid gap-2">
                            <h3 class="text-[15px] font-extrabold">{{ $t('hand.received') }}</h3>
                            <p @class(['text-[14px]', 'font-semibold text-warning' => $heldDays > 0 && $age >= $heldDays, 'text-ink-muted' => ! ($heldDays > 0 && $age >= $heldDays)])>
                                {{ $age === 0 ? $t('hand.since_today') : trans_choice('finance::finance.hand.since_days', $age, ['count' => $age]) }}
                                {{ $heldDays > 0 ? trans_choice('finance::finance.hand.alert_after', $heldDays, ['count' => $heldDays]) : $t('hand.alert_off') }}
                            </p>
                            <ul class="grid divide-y divide-line rounded-sm border border-line">
                                @foreach ($batches as $b)
                                    @php $be = $b['entry']; $bw = $be->occurred_at->setTimezone($zones[$be->branch_id] ?? $tz); @endphp
                                    <li wire:key="b-{{ $be->id }}" class="flex items-center gap-3 px-3 py-2.5">
                                        <div class="min-w-0 flex-1 leading-tight">
                                            <p class="font-bold">{{ $bw->isoFormat('dddd D MMMM, HH:mm') }}</p>
                                            <p class="text-[13px] text-ink-muted">{{ $be->label }}</p>
                                        </div>
                                        <div class="shrink-0 text-right">
                                            <p class="font-extrabold tabular-nums">{{ \App\Support\Money\Money::of($b['left'], $be->currency)->format($locale) }}</p>
                                            @if ($b['left'] < $be->amount_minor)<p class="text-[12px] text-ink-muted">{{ $t('hand.partly', ['amount' => $be->amount()->format($locale)]) }}</p>@endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                            <p class="text-[13px] text-ink-muted">{{ $t('hand.oldest_first') }}</p>
                        </div>
                    @endif

                    @if ($acc->kind === \App\Modules\Finance\Enums\AccountKind::Safe)
                        <p class="flex items-center gap-2 text-[14px] text-ink-muted">
                            <x-ui.icon name="calculator" :size="16" class="shrink-0" />
                            @if ($lastCount === null)
                                {{ $t('count.never') }}
                            @else
                                @php $lc = $lastCount->created_at->setTimezone($zones[$acc->branch_id] ?? $tz); $lg = $lastCount->counted_minor - $lastCount->expected_minor; @endphp
                                {{ $t($lg === 0 ? 'count.last_ok' : 'count.last_gap', ['when' => $lc->isoFormat('D MMM, HH:mm'), 'by' => $people[$lastCount->created_by] ?? '', 'gap' => ($lg > 0 ? '+' : "\u{2212}").\App\Support\Money\Money::of(abs($lg), $lastCount->currency)->format($locale)]) }}
                            @endif
                        </p>
                    @endif

                    @if ($mayRead || $lastStatement !== null)
                        <p class="flex items-center gap-2 text-[14px] text-ink-muted">
                            <x-ui.icon name="clipboard-check" :size="16" class="shrink-0" />
                            @if ($lastStatement === null)
                                {{ $t('statement.never') }}
                            @else
                                @php $ls = $lastStatement->created_at->setTimezone($zones[$acc->branch_id] ?? $tz); $sg = $lastStatement->balance_minor - $lastStatement->expected_minor; @endphp
                                {{ $t($sg === 0 ? 'statement.last_ok' : 'statement.last_gap', ['when' => $ls->isoFormat('D MMM, HH:mm'), 'by' => $people[$lastStatement->created_by] ?? '', 'gap' => ($sg > 0 ? '+' : "\u{2212}").\App\Support\Money\Money::of(abs($sg), $lastStatement->currency)->format($locale)]) }}
                            @endif
                        </p>
                    @endif

                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                        <h3 class="text-[15px] font-extrabold">{{ $t('journal.title') }} <span class="font-semibold text-ink-muted">· {{ trans_choice('finance::finance.journal.count', $journal['count'], ['count' => $journal['count']]) }}</span></h3>
                        @if ($mayTick)<p class="text-[13px] text-ink-muted">{{ $t('statement.tick_hint') }}</p>@endif
                    </div>
                    @if ($journal['rows'] === [])
                        <p class="rounded-sm bg-surface-sunken px-4 py-6 text-center text-ink-muted">{{ $t('journal.empty') }}</p>
                    @else
                        <ol class="grid divide-y divide-line border-y border-line">
                            @foreach ($journal['rows'] as $row)
                                @php $e = $row['entry']; $when = $e->occurred_at->setTimezone($zones[$e->branch_id] ?? $tz); @endphp
                                <li wire:key="e-{{ $e->id }}" class="grid gap-2 py-3">
                                    <div class="flex items-start gap-3">
                                        @if ($mayTick)
                                            @php $ticked = in_array($e->id, $checked, true); @endphp
                                            <button type="button" wire:click="toggleCheck({{ $e->id }})" role="checkbox" aria-checked="{{ $ticked ? 'true' : 'false' }}" aria-label="{{ $t('statement.tick') }}"
                                                    @class(['ng-press -m-1 flex size-8 shrink-0 items-center justify-center rounded-sm', 'text-success' => $ticked, 'text-ink-muted' => ! $ticked])>
                                                <span @class(['flex size-5 items-center justify-center rounded-[4px] border-2', 'border-success bg-success text-ink-inverse' => $ticked, 'border-line-control bg-surface' => ! $ticked])>@if ($ticked)<x-ui.icon name="check" :size="14" :stroke="3" />@endif</span>
                                            </button>
                                        @endif
                                        <div class="w-16 shrink-0 text-[13px] leading-tight text-ink-muted">
                                            <span class="block font-bold text-ink">{{ $when->isoFormat('D MMM') }}</span>{{ $when->isoFormat('HH:mm') }}
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p class="font-bold">{{ $e->kind->label() }}@if ($e->label !== null && $e->label !== '')<span class="font-semibold"> · {{ $e->label }}</span>@endif</p>
                                            @if ($e->note !== null && $e->note !== '')<p class="text-[13px] text-ink-muted">{{ $e->note }}</p>@endif
                                        </div>
                                        <div class="shrink-0 text-right">
                                            <p @class(['font-extrabold tabular-nums', 'text-success' => $row['amount']->isPositive()])>{{ $row['amount']->isPositive() ? '+' : "\u{2212}" }}{{ $abs($row['amount']) }}</p>
                                            <p class="text-[12px] tabular-nums text-ink-muted">{{ $row['after']->format($locale) }}</p>
                                        </div>
                                    </div>
                                    @if ($row['sortable'] && $direction)
                                        @if ($sortEntry !== null && $sortEntry->id === $e->id)
                                            <div class="ml-[4.75rem] flex flex-wrap items-center gap-2">
                                                <label for="sort-target" class="sr-only">{{ $t('unsorted.to') }}</label>
                                                <select id="sort-target" wire:model="sortTarget" class="h-11 min-w-0 flex-1 rounded-sm border border-line-control bg-surface px-3 text-[15px] focus:border-ink focus:outline-none">
                                                    <option value="">{{ $t('unsorted.to') }}</option>
                                                    @foreach ($sortChoices as $choice)
                                                        <option value="{{ $choice->public_id }}">{{ $choice->title() }}</option>
                                                    @endforeach
                                                </select>
                                                <x-ui.button wire:click="sort" class="h-11">{{ $t('unsorted.confirm') }}</x-ui.button>
                                                <x-ui.button variant="ghost" wire:click="cancelSort" class="h-11">{{ $t('cancel') }}</x-ui.button>
                                            </div>
                                        @else
                                            <button type="button" wire:click="startSort({{ $e->id }})" class="ml-[4.75rem] inline-flex min-h-9 items-center gap-1.5 justify-self-start rounded-sm px-2 text-[14px] font-bold text-brand-ink hover:bg-surface-sunken">
                                                <x-ui.icon name="arrow-right" :size="15" />{{ $t('unsorted.sort') }}
                                            </button>
                                        @endif
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                        @if ($journal['more'])
                            <p class="text-[13px] text-ink-muted">{{ $t('journal.more') }}</p>
                        @endif
                    @endif
                    <p class="text-[13px] text-ink-muted">{{ $t('journal.never_erased') }}</p>
                </section>
            @endif
        </div>
    @endif
</div>
