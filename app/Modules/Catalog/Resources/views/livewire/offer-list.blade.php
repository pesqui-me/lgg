@php
    $l = fn (string $key, array $replace = []): string => __('catalog::catalog.list.'.$key, $replace);
    $families = [
        'membership' => 'bg-ink text-ink-inverse',
        'pass' => 'bg-brand-soft text-brand-ink',
        'single' => 'bg-surface-sunken text-ink',
        'trial' => 'bg-success-soft text-success',
    ];
    $states = [
        'on_sale' => 'bg-success-soft text-success',
        'draft' => 'bg-surface-sunken text-ink-muted',
        'not_here' => 'bg-warning-soft text-warning',
        'archived' => 'bg-surface-sunken text-ink-muted',
    ];
@endphp
<div class="grid grid-cols-1 gap-4">
    <header class="flex flex-wrap items-center gap-x-5 gap-y-3">
        <div class="min-w-0">
            <h1 class="text-[34px] font-extrabold leading-none tracking-tight ng-condensed">{{ $l('title') }}</h1>
            <p class="mt-1 text-[13px] text-ink-muted">{{ $l('intro') }}</p>
        </div>
        @if ($total > 0)
            <label class="ml-auto flex h-12 min-w-0 flex-[1_1_16rem] items-center gap-2.5 rounded-sm border border-line-control bg-surface px-3.5 text-ink-muted focus-within:border-ink md:max-w-[26rem]">
                <x-ui.icon name="search" :size="20" />
                <span class="sr-only">{{ $l('search') }}</span>
                <input type="search" wire:model.live.debounce.200ms="search" placeholder="{{ $l('search_hint') }}" autocomplete="off"
                       class="h-full min-w-0 flex-1 bg-transparent text-base font-medium text-ink outline-none placeholder:text-ink-muted">
            </label>
        @endif
        @if ($canManage)
            <div @class(['flex flex-wrap gap-2.5', 'ml-auto' => $total === 0])>
                @if ($total > 0)
                    <x-ui.button variant="secondary" :href="route('catalog.promotions.create')" wire:navigate class="h-12"><x-ui.icon name="percent" :size="18" />{{ __('catalog::catalog.promotions.new') }}</x-ui.button>
                @endif
                <x-ui.button :href="route('catalog.offers.create')" wire:navigate class="h-12"><x-ui.icon name="plus" :size="20" />{{ $l('new') }}</x-ui.button>
            </div>
        @endif
    </header>

    @if ($notice !== '' && $order === [])
        <p role="status" wire:key="notice-{{ md5($notice) }}" class="flex items-center gap-2 rounded-sm border border-line bg-surface px-4 py-3 text-[15px] font-semibold">
            <x-ui.icon name="circle-check" :size="18" class="text-success" />{{ $notice }}
        </p>
    @endif
    @if ($error !== '')
        <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
            <x-ui.icon name="circle-alert" :size="18" />{{ $error }}
        </p>
    @endif

    @if ($promotions['rows'] !== [] || $promotions['past'] > 0)
        <section aria-label="{{ __('catalog::catalog.promotions.title') }}" class="grid grid-cols-1 gap-2.5">
            @if ($promotions['rows'] !== [])
                <div class="grid grid-cols-1 gap-2.5 [grid-template-columns:repeat(auto-fill,minmax(min(100%,22rem),1fr))]">
                    @foreach ($promotions['rows'] as $promo)
                        <div wire:key="live-{{ $promo['publicId'] }}" class="min-w-0">@include('catalog::partials.promotion-row', ['promo' => $promo, 'canManage' => $canManage])</div>
                    @endforeach
                </div>
            @endif
            <a href="{{ route('catalog.promotions') }}" wire:navigate class="justify-self-start text-[13px] font-semibold text-brand-ink hover:underline">{{ trans_choice('catalog::catalog.promotions.see_all', $promotions['past'], ['count' => $promotions['past']]) }}</a>
        </section>
    @endif

    @if ($total === 0 && $filter !== 'archived' && $canManage)
        {{-- Installation neuve : le catalogue de départ, en brouillon. --}}
        @php($picked = count(array_filter($starter)))
        <section aria-labelledby="starter-title" class="flex max-w-[55rem] flex-col gap-5 rounded-md border border-line bg-surface p-5 sm:p-7">
            <div class="flex items-start gap-4">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-sm bg-brand-soft text-brand-ink"><x-ui.icon name="sparkles" :size="24" /></span>
                <div>
                    <h2 id="starter-title" class="text-2xl font-extrabold tracking-tight ng-condensed">{{ __('catalog::catalog.starter.title') }}</h2>
                    <p class="mt-1 max-w-[60ch] text-[15px] text-ink-muted">{{ __('catalog::catalog.starter.text') }}</p>
                </div>
            </div>
            <div role="group" aria-label="{{ __('catalog::catalog.starter.label') }}" class="grid gap-2.5 [grid-template-columns:repeat(auto-fill,minmax(min(100%,15rem),1fr))]">
                @foreach ($starter as $template => $on)
                    <button type="button" wire:key="starter-{{ $template }}" wire:click="pickStarter('{{ $template }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                            @class(['ng-press flex items-start gap-3 rounded-md border-2 p-3.5 text-left', 'border-ink bg-surface' => $on, 'border-line bg-ground/60 hover:border-line-control' => ! $on])>
                        <span @class(['mt-0.5 flex size-[22px] shrink-0 items-center justify-center rounded-xs border-2 border-ink', 'bg-ink text-ink-inverse' => $on, 'bg-surface text-transparent' => ! $on])><x-ui.icon name="check" :size="14" :stroke="3" /></span>
                        <span class="min-w-0">
                            <span class="block text-[16px] font-extrabold">{{ __('catalog::catalog.starter.templates.'.$template.'.name') }}</span>
                            <span class="mt-0.5 block text-[13px] text-ink-muted">{{ __('catalog::catalog.starter.templates.'.$template.'.what') }}</span>
                        </span>
                    </button>
                @endforeach
            </div>
            <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                <x-ui.button class="h-12" wire:click="createStarter" wire:loading.attr="disabled" wire:target="createStarter" :disabled="$picked === 0">
                    {{ $picked > 0 ? trans_choice('catalog::catalog.starter.create', $picked, ['count' => $picked]) : __('catalog::catalog.starter.none') }}
                </x-ui.button>
                <a href="{{ route('catalog.offers.create') }}" wire:navigate class="text-[15px] font-bold text-brand-ink hover:underline">{{ __('catalog::catalog.starter.scratch') }}</a>
            </div>
        </section>
    @elseif ($total === 0 && $filter !== 'archived')
        <section class="flex max-w-[52rem] flex-col gap-4 rounded-md border border-line bg-surface p-6 sm:p-7">
            <div class="flex items-start gap-4">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-sm bg-brand-soft text-brand-ink"><x-ui.icon name="sparkles" :size="24" /></span>
                <div>
                    <h2 class="text-2xl font-extrabold tracking-tight ng-condensed">{{ $l('empty_title') }}</h2>
                    <p class="mt-1 max-w-[60ch] text-[15px] text-ink-muted">{{ $l('empty_text') }}</p>
                </div>
            </div>
            @if ($canManage)
                <div><x-ui.button :href="route('catalog.offers.create')" wire:navigate class="h-12"><x-ui.icon name="plus" :size="20" />{{ $l('empty_cta') }}</x-ui.button></div>
            @endif
        </section>
    @else
        <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
            <div role="group" aria-label="{{ $l('filters.label') }}" class="-mx-1 flex min-w-0 gap-2 overflow-x-auto px-1 pb-1 [scrollbar-width:thin]">
                @foreach ($chips as $chip)
                    @php($on = $filter === $chip['key'])
                    <button type="button" wire:key="chip-{{ $chip['key'] }}" wire:click="pick('{{ $chip['key'] }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                            @class([
                                'ng-press inline-flex h-10 shrink-0 items-center gap-2 rounded-full border px-3.5 text-[14px] font-semibold whitespace-nowrap',
                                'border-ink bg-ink text-ink-inverse' => $on,
                                'border-line-control bg-surface text-ink hover:border-ink hover:bg-surface-sunken' => ! $on,
                            ])>
                        @if ($chip['key'] === 'archived')
                            <x-ui.icon name="archive" :size="15" />
                        @endif
                        <span>{{ $chip['label'] }}</span>
                        <span @class(['rounded-full px-1.5 text-[12px] font-bold tabular-nums', 'bg-white/15' => $on, 'bg-surface-sunken text-ink-muted' => ! $on])>{{ $chip['count'] }}</span>
                    </button>
                @endforeach
            </div>
            @if ($canManage && $total > 1)
                <button type="button" wire:click="toggleOrdering" aria-pressed="{{ $ordering ? 'true' : 'false' }}" wire:loading.attr="disabled" wire:target="toggleOrdering"
                        @class(['ng-press inline-flex h-10 shrink-0 items-center gap-2 rounded-sm border px-3.5 text-[14px] font-semibold', 'border-ink bg-ink text-ink-inverse' => $ordering, 'border-line-control bg-surface hover:bg-surface-sunken' => ! $ordering])>
                    <x-ui.icon name="grip-vertical" :size="16" />{{ $l('order') }}
                </button>
            @endif
            @if ($branches !== [] && ! $ordering)
                <div class="ml-auto flex items-center gap-2.5">
                    <span class="text-[13px] font-bold text-ink-muted">{{ $l('prices_of') }}</span>
                    <div role="group" aria-label="{{ $l('prices_branch') }}" class="flex rounded-sm border border-line-control bg-surface p-0.5">
                        @foreach ($branches as $id => $branchName)
                            <button type="button" wire:key="branch-{{ $id }}" wire:click="showBranch({{ $id }})" aria-pressed="{{ $branch === $id ? 'true' : 'false' }}"
                                    @class(['ng-press h-9 rounded-xs px-3 text-[14px] font-semibold whitespace-nowrap', 'bg-ink text-ink-inverse' => $branch === $id, 'text-ink hover:bg-surface-sunken' => $branch !== $id])>{{ $branchName }}</button>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        @if ($order !== [])
            <section aria-labelledby="order-title" class="max-w-[46rem] rounded-md border border-line bg-surface"
                     x-data="{ ids: @js(array_column($order, 'publicId')), grab: null, drag: null, over: null,
                               move(from, to) { if (from === to || to < 0 || to >= this.ids.length) return; const next = [...this.ids]; const [id] = next.splice(from, 1); next.splice(to, 0, id); this.ids = next; this.$wire.reorder(next) } }">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line px-4 py-3.5 sm:px-5">
                    <div class="min-w-0 flex-[1_1_20rem]">
                        <h2 id="order-title" class="text-[17px] font-extrabold">{{ $l('order_title') }}</h2>
                        <p class="mt-0.5 text-[13px] text-ink-muted">{{ $l('order_hint') }}</p>
                    </div>
                    @if ($notice !== '')
                        <p role="status" wire:key="order-notice-{{ md5($notice) }}" class="flex items-center gap-1.5 text-[14px] font-semibold"><x-ui.icon name="circle-check" :size="17" class="text-success" />{{ $notice }}</p>
                    @endif
                    <x-ui.button variant="secondary" class="ml-auto" wire:click="toggleOrdering">{{ $l('order_done') }}</x-ui.button>
                </div>
                <ol class="divide-y divide-line" wire:loading.class="opacity-70" wire:target="reorder">
                    @foreach ($order as $i => $row)
                        <li wire:key="order-{{ $row['publicId'] }}"
                            x-bind:draggable="grab === {{ $i }}"
                            x-on:dragstart="drag = {{ $i }}; $event.dataTransfer.effectAllowed = 'move'"
                            x-on:dragover.prevent="over = {{ $i }}"
                            x-on:dragleave="over === {{ $i }} && (over = null)"
                            x-on:drop.prevent="drag !== null && move(drag, {{ $i }}); over = null"
                            x-on:dragend="grab = null; drag = null; over = null"
                            x-bind:class="{ 'opacity-50': drag === {{ $i }}, 'bg-brand-soft': over === {{ $i }} && drag !== {{ $i }} }"
                            class="flex min-h-14 items-center gap-3 px-2 py-1.5 sm:px-3">
                            <span x-on:pointerdown="grab = {{ $i }}" x-on:pointerup="grab = null" aria-hidden="true"
                                  class="flex h-11 w-7 shrink-0 cursor-grab items-center justify-center text-ink-muted active:cursor-grabbing"><x-ui.icon name="grip-vertical" :size="18" /></span>
                            <span class="w-5 shrink-0 text-right text-[13px] font-bold tabular-nums text-ink-muted">{{ $i + 1 }}</span>
                            <span class="flex size-7 shrink-0 items-center justify-center rounded-xs {{ $families[$row['kind']] }}"><x-ui.icon :name="$row['icon']" :size="16" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-[15px] font-bold">{{ $row['name'] }}</span>
                                @php($sub = array_filter([mb_strtolower($row['family']) !== mb_strtolower($row['name']) ? $row['family'] : null, $row['counterOnly'] ? __('catalog::catalog.badges.counter_only') : null]))
                                @if ($sub !== [])
                                    <span class="block truncate text-[12.5px] text-ink-muted">{{ implode(' · ', $sub) }}</span>
                                @endif
                            </span>
                            @if ($row['draft'])
                                <span class="hidden rounded-full bg-surface-sunken px-2.5 py-0.5 text-[12px] font-bold text-ink-muted sm:inline">{{ __('catalog::catalog.status.draft') }}</span>
                            @endif
                            <button type="button" x-on:click="move({{ $i }}, {{ $i - 1 }})" @disabled($i === 0) aria-label="{{ $l('order_up', ['name' => $row['name']]) }}"
                                    class="ng-press flex size-11 shrink-0 items-center justify-center rounded-sm text-ink-muted hover:bg-surface-sunken hover:text-ink disabled:invisible"><x-ui.icon name="arrow-up" :size="18" /></button>
                        </li>
                    @endforeach
                </ol>
            </section>
        @elseif ($cards === [])
            <div class="flex flex-col items-center gap-2 rounded-md border border-line bg-surface px-5 py-10 text-center">
                <p class="text-lg font-extrabold">{{ $filter === 'archived' && $search === '' ? $l('empty_archived') : $l('no_match') }}</p>
                @if ($search !== '')
                    <p class="text-sm text-ink-muted">{{ $l('no_match_hint') }}</p>
                @endif
            </div>
        @else
            <div class="grid gap-3.5 [grid-template-columns:repeat(auto-fill,minmax(min(100%,19rem),1fr))]" wire:loading.class="opacity-70" wire:target="pick,showBranch,search">
                @foreach ($cards as $card)
                    <article wire:key="offer-{{ $card['publicId'] }}" @class([
                        'relative flex flex-col gap-3 rounded-md border border-line bg-surface p-4 transition-shadow',
                        'hover:border-ink-muted hover:shadow-[0_2px_10px_rgba(0,0,0,.06)]',
                        'bg-surface-sunken/50' => $card['archived'] || $card['draft'],
                    ])>
                        <div class="flex items-center gap-2">
                            <span class="flex size-7 items-center justify-center rounded-xs {{ $families[$card['kind']] }}"><x-ui.icon :name="$card['icon']" :size="16" /></span>
                            <span class="text-[12px] font-bold uppercase tracking-[.06em] text-ink-muted">{{ $card['family'] }}</span>
                            <span class="ml-auto inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[12px] font-bold {{ $states[$card['status']] }}">
                                <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $card['statusLabel'] }}
                            </span>
                        </div>
                        <div>
                            <h2 class="text-[22px] font-extrabold leading-tight tracking-tight ng-condensed">
                                <a href="{{ route('catalog.offers.show', $card['publicId']) }}" wire:navigate class="after:absolute after:inset-0 after:rounded-md focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-ink">{{ $card['name'] }}</a>
                            </h2>
                            <p class="mt-1.5 flex min-w-0 items-center gap-1.5 text-ink-muted">
                                <span class="shrink-0 rounded-xs bg-surface-sunken px-1.5 py-0.5 font-mono text-[12.5px] font-semibold text-ink">{{ $card['code'] }}</span>
                                @if ($card['locked'])
                                    <span title="{{ $l('locked') }}" class="flex"><x-ui.icon name="lock" :size="14" /><span class="sr-only">{{ $l('locked') }}</span></span>
                                @endif
                                <span class="truncate text-[13px]">{{ $card['access'] }}</span>
                            </p>
                        </div>
                        <ul class="border-t border-line/70">
                            @foreach ($card['rows'] as $row)
                                <li class="flex items-center gap-3 border-b border-line/50 py-2">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-[14px] font-bold">{{ $row['label'] }}</p>
                                        @if ($row['perMonth'])
                                            <p class="truncate text-[12px] text-ink-muted">{{ $row['perMonth'] }}@if ($row['saving'] > 0)<span class="ml-1.5 font-bold text-success">−{{ $row['saving'] }} %</span>@endif</p>
                                        @endif
                                        @if ($row['next'])
                                            <p class="mt-0.5 flex items-center gap-1 text-[12px] font-semibold text-brand-ink"><x-ui.icon name="calendar" :size="13" />{{ $row['next'] }}</p>
                                        @endif
                                    </div>
                                    <div class="shrink-0 text-right">
                                        @if ($row['was'])<p class="text-[12px] text-ink-muted line-through tabular-nums">{{ $row['was'] }}</p>@endif
                                        <p @class(['text-[16px] font-extrabold tabular-nums whitespace-nowrap', 'text-brand-ink' => $row['was'], 'text-ink-muted font-semibold text-[14px]' => $row['price'] === null])>{{ $row['price'] ?? ($card['priced'] ? $l('not_priced') : $l('to_price')) }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if ($card['figures'] !== null && $card['status'] === 'on_sale')
                            <p class="flex items-center gap-1.5 text-[13px] text-ink-muted"><x-ui.icon name="users" :size="15" />{{ $card['kind'] === 'single' ? $l('figures_single', ['sales' => $card['figures']['sales']]) : $l('figures', ['active' => $card['figures']['active'], 'sales' => $card['figures']['sales']]) }}</p>
                        @endif
                        @if ($card['badges'] !== [])
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($card['badges'] as $badge)
                                    <span class="rounded-full border border-line px-2.5 py-0.5 text-[12px] font-semibold text-ink-muted">{{ $badge }}</span>
                                @endforeach
                            </div>
                        @endif
                        @if ($canManage && ($card['draft'] || $card['archived']))
                            <div class="relative z-10 mt-auto flex flex-wrap gap-2 pt-1">
                                @if ($card['archived'])
                                    <button type="button" wire:click="restore('{{ $card['publicId'] }}')" class="ng-press inline-flex h-10 items-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-[14px] font-semibold hover:bg-surface-sunken">
                                        <x-ui.icon name="refresh-cw" :size="16" />{{ $l('restore') }}
                                    </button>
                                @elseif (! $card['priced'])
                                    <a href="{{ route('catalog.offers.edit', $card['publicId']) }}" wire:navigate class="ng-press inline-flex h-10 items-center gap-2 rounded-sm bg-brand px-3.5 text-[14px] font-bold text-on-brand hover:bg-brand-strong">
                                        <x-ui.icon name="tag" :size="16" />{{ $l('set_prices') }}
                                    </a>
                                @else
                                    <button type="button" wire:click="publish('{{ $card['publicId'] }}')" class="ng-press inline-flex h-10 items-center gap-2 rounded-sm bg-brand px-3.5 text-[14px] font-bold text-on-brand hover:bg-brand-strong">
                                        <x-ui.icon name="check" :size="16" />{{ $l('publish') }}
                                    </button>
                                @endif
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    @endif
</div>
