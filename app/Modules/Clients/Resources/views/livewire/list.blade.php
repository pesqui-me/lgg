@php
    $l = fn (string $key, array $replace = []): string => __('clients::clients.list.'.$key, $replace);
    $tones = [
        'success' => 'bg-success-soft text-success',
        'warning' => 'bg-warning-soft text-warning',
        'danger' => 'bg-danger-soft text-danger',
        'neutral' => 'bg-surface-sunken text-ink-muted',
    ];
    $grid = 'md:grid md:grid-cols-[2.75rem_minmax(14rem,1.7fr)_minmax(11rem,1.3fr)_minmax(6rem,.6fr)_minmax(10.5rem,10.5rem)] md:items-center md:gap-3';
    $icon = 'ng-press inline-flex size-10 shrink-0 items-center justify-center rounded-sm';
@endphp
<div class="grid gap-4" x-data="{ sel: $wire.entangle('selected') }">
    <header class="flex flex-wrap items-center gap-x-5 gap-y-3">
        <div class="min-w-0">
            <h1 class="text-[34px] font-extrabold leading-none tracking-tight ng-condensed">{{ $l('title') }}</h1>
            <p class="mt-1 text-[13px] text-ink-muted">{{ trans_choice('clients::clients.list.count', $total, ['count' => number_format($total, 0, ',', ' ')]) }}</p>
        </div>
        <label class="ml-auto flex h-12 min-w-0 flex-[1_1_18rem] items-center gap-2.5 rounded-sm border border-line-control bg-surface px-3.5 text-ink-muted focus-within:border-ink md:max-w-[34rem]">
            <x-ui.icon name="search" :size="20" />
            <span class="sr-only">{{ $l('search') }}</span>
            <input id="f-search" type="search" wire:model.live.debounce.250ms="search" placeholder="{{ $l('search_hint') }}" autocomplete="off"
                   class="h-full min-w-0 flex-1 bg-transparent text-base font-medium text-ink outline-none placeholder:text-ink-muted">
            <span wire:loading.delay wire:target="search" class="text-ink-muted"><x-ui.icon name="loader-circle" :size="18" class="animate-spin" /></span>
        </label>
        @can('clients.import')
            <x-ui.button variant="secondary" :href="route('settings.clients-import')" wire:navigate class="h-12" title="{{ __('clients::clients.import.title') }}">
                <x-ui.icon name="upload" :size="20" /><span class="max-sm:sr-only">{{ $l('import') }}</span>
            </x-ui.button>
        @endcan
        @if ($exportable)
            {{-- La liste telle qu'elle est affichée ; envoyé par formulaire, la recherche ne passe pas dans l'adresse. --}}
            <form method="POST" action="{{ route('clients.export') }}" class="contents">
                @csrf
                <input type="hidden" name="filtre" value="{{ $filter }}">
                <input type="hidden" name="q" value="{{ $search }}">
                <input type="hidden" name="tri" value="{{ $sort }}">
                <x-ui.button type="submit" variant="secondary" class="h-12" title="{{ $l('export_hint') }}">
                    <x-ui.icon name="download" :size="20" /><span class="max-sm:sr-only">{{ $l('export') }}</span>
                </x-ui.button>
            </form>
        @endif
        @if ($canManage)
            <x-ui.button :href="route('clients.create')" wire:navigate class="h-12"><x-ui.icon name="plus" :size="20" />{{ $l('new') }}</x-ui.button>
        @endif
    </header>

    <div role="group" aria-label="{{ $l('filters.label') }}" class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1 [scrollbar-width:thin] md:flex-wrap md:overflow-visible">
        @foreach ($chips as $chip)
            @php($on = $filter === $chip['key'])
            @if (! $loop->first && $chip['kind'] !== $chips[$loop->index - 1]['kind'])
                <span class="my-2 w-px shrink-0 bg-line" aria-hidden="true"></span>
            @endif
            <button type="button" wire:key="chip-{{ $chip['key'] }}" wire:click="pick('{{ $chip['key'] }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                    @class([
                        'ng-press inline-flex h-10 shrink-0 items-center gap-2 rounded-full border px-3.5 text-[14px] font-semibold whitespace-nowrap',
                        'border-ink bg-ink text-ink-inverse' => $on,
                        'border-line-control bg-surface text-ink hover:border-ink hover:bg-surface-sunken' => ! $on,
                    ])>
                @if ($chip['kind'] === 'convention')
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="{{ $chip['color'] }}" stroke="{{ $chip['color'] }}" stroke-width="1.75" stroke-linejoin="round" aria-hidden="true" class="shrink-0">{!! \App\Support\Ui\Icons::paths('shield') !!}</svg>
                @elseif ($chip['kind'] === 'tag')
                    <x-ui.icon name="tag" :size="15" />
                @elseif ($chip['kind'] === 'archived')
                    <x-ui.icon name="archive" :size="15" />
                @endif
                <span>{{ $chip['label'] }}</span>
                <span @class(['rounded-full px-1.5 text-[12px] font-bold tabular-nums', 'bg-white/15' => $on, 'bg-surface-sunken text-ink-muted' => ! $on])>{{ number_format($chip['count'], 0, ',', ' ') }}</span>
            </button>
        @endforeach
    </div>

    @if ($notice !== '')
        <p role="status" class="flex items-center gap-2 rounded-sm border border-line bg-surface px-4 py-3 text-[15px] font-semibold">
            <x-ui.icon name="check" :size="18" class="text-success" />{{ $notice }}
        </p>
    @endif

    <section aria-label="{{ $l('title') }}" class="relative overflow-hidden rounded-md border border-line bg-surface" wire:loading.class="opacity-70" wire:target="pick,sort,gotoPage,nextPage,previousPage">
        <div class="{{ $grid }} hidden h-11 border-b border-line bg-surface-sunken/60 px-4 text-[12px] font-bold uppercase tracking-[.04em] text-ink-muted">
            <span class="flex justify-center">
                @if ($selectable && $rows !== [])
                    @php($pageIds = array_column($rows, 'id'))
                    <input type="checkbox" aria-label="{{ $l('select_page') }}" class="size-5 cursor-pointer accent-[var(--ng-ink)]"
                           x-bind:checked="@js($pageIds).every(id => sel.includes(id))"
                           x-on:change="$event.target.checked ? sel = [...new Set([...sel, ...@js($pageIds)])] : sel = sel.filter(id => ! @js($pageIds).includes(id))">
                @endif
            </span>
            <span>{{ $l('col_client') }}</span>
            <span>{{ $l('col_offer') }}</span>
            <span>{{ $l('col_since') }}</span>
            <span class="flex justify-end">
                @if (! $ordered && $filter !== 'pre')
                    <label class="inline-flex items-center gap-1.5 normal-case tracking-normal">
                        <span class="sr-only">{{ $l('sort.label') }}</span>
                        <select wire:model.live="sort" class="h-8 cursor-pointer rounded-xs border border-transparent bg-transparent pr-1 text-[13px] font-semibold text-ink hover:border-line-control">
                            <option value="recent">{{ $l('sort.recent') }}</option>
                            <option value="name">{{ $l('sort.name') }}</option>
                        </select>
                    </label>
                @elseif ($ordered)
                    <span class="normal-case tracking-normal text-[13px]">{{ $l('sort.'.$filter) }}</span>
                @endif
            </span>
        </div>

        {{-- Pré-inscriptions : pas encore des fiches, l'accueil les finit en un clic. --}}
        @if ($pre !== [])
            <div @class(['border-b border-line', 'bg-brand-soft/40' => $filter !== 'pre'])>
                @if ($filter !== 'pre')
                    <p class="flex flex-wrap items-center justify-between gap-2 px-4 pt-3 text-[13px] font-bold text-brand-ink">
                        <span class="inline-flex items-center gap-1.5"><x-ui.icon name="qr-code" :size="16" />{{ trans_choice('clients::clients.list.pre_waiting', $preCount, ['count' => $preCount]) }}</span>
                        @if ($preCount > count($pre))
                            <button type="button" wire:click="pick('pre')" class="font-semibold underline-offset-2 hover:underline">{{ $l('pre_all') }}</button>
                        @endif
                    </p>
                @endif
                <ul>
                    @foreach ($pre as $p)
                        <li wire:key="pre-{{ $p['code'] }}" class="{{ $grid }} flex flex-wrap items-center gap-3 px-4 py-2.5 [&:not(:last-child)]:border-b [&:not(:last-child)]:border-line/70">
                            <span class="hidden md:block"></span>
                            <span class="flex min-w-0 flex-[1_1_100%] items-center gap-3 md:flex-none">
                                @if ($p['photo'])
                                    <img src="{{ $p['photo'] }}" alt="" class="size-11 shrink-0 rounded-full object-cover">
                                @else
                                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full border-2 border-dashed border-brand bg-brand-soft text-[14px] font-extrabold text-brand-ink" aria-hidden="true">{{ $p['initials'] }}</span>
                                @endif
                                <span class="min-w-0">
                                    <span class="block truncate text-base font-bold">{{ $p['name'] }}</span>
                                    <span class="block truncate text-[13px] text-ink-muted">{{ $p['phone'] }}</span>
                                </span>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="hidden h-6 items-center gap-1.5 rounded-full bg-brand-soft px-2.5 text-[12px] font-bold text-brand-ink md:inline-flex">{{ $l('state.pre') }}</span>
                                <span class="block truncate text-[13px] text-ink-muted md:mt-0.5">{{ $l('pre_meta', ['since' => $p['since'], 'date' => $p['expires']]) }}</span>
                            </span>
                            <span class="hidden text-sm text-ink-muted md:block">—</span>
                            <span class="ml-auto flex justify-end">
                                @if ($canManage)
                                    <a href="{{ $p['resume'] }}" wire:navigate class="ng-press inline-flex h-10 items-center rounded-sm bg-brand px-3.5 text-sm font-extrabold text-on-brand hover:bg-brand-strong">{{ $l('pre_finish') }}</a>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($clients !== null)
            @if ($rows === [])
                @if ($pre === [])
                    <div class="flex flex-col items-center gap-2.5 px-5 py-12 text-center">
                        <p class="text-lg font-extrabold">{{ $search !== '' || $filter !== 'all' ? $l('no_match') : $l('empty') }}</p>
                        <p class="max-w-md text-sm text-ink-muted">{{ $search !== '' ? $l('no_match_hint') : ($filter !== 'all' ? $l('no_match_filter') : $l('empty_hint')) }}</p>
                        @if ($canManage && $filter !== 'archived')
                            <x-ui.button :href="route('clients.create', $search !== '' ? ['q' => $search] : [])" wire:navigate class="mt-1"><x-ui.icon name="user-plus" :size="18" />{{ $l('new') }}</x-ui.button>
                        @endif
                    </div>
                @endif
            @else
                <ul>
                    @foreach ($rows as $row)
                        @php($status = $row['status'])
                        <li wire:key="client-{{ $row['id'] }}" class="{{ $grid }} relative flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-line/70 px-4 py-2.5 last:border-b-0 hover:bg-surface-sunken/50"
                            x-bind:class="sel.includes(@js($row['id'])) && 'bg-brand-soft/50 hover:bg-brand-soft/60'">
                            <span class="flex w-5 justify-center md:w-auto">
                                @if ($selectable)
                                    <input type="checkbox" value="{{ $row['id'] }}" x-model="sel" aria-label="{{ $l('select', ['name' => $row['name']]) }}" class="relative z-10 size-5 cursor-pointer accent-[var(--ng-ink)]">
                                @endif
                            </span>
                            <a href="{{ route('clients.show', $row['id']) }}" wire:navigate class="flex min-w-0 flex-[1_1_calc(100%-2rem)] items-center gap-3 after:absolute md:flex-none after:inset-0 after:content-['']" aria-label="{{ $l('open', ['name' => $row['name']]) }}">
                                @if ($row['photo'])
                                    <img src="{{ $row['photo'] }}" alt="" loading="lazy" class="size-11 shrink-0 rounded-full bg-surface-sunken object-cover">
                                @else
                                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full border-2 border-dashed border-brand bg-brand-soft text-[14px] font-extrabold text-brand-ink" aria-hidden="true">{{ $row['initials'] }}</span>
                                @endif
                                <span class="min-w-0">
                                    <span class="block truncate text-base font-bold">{{ $row['name'] }}</span>
                                    <span class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[13px] text-ink-muted">
                                        <span class="font-mono tracking-wide">{{ $row['code'] }}</span>
                                        @if ($row['phone'] !== '')<span aria-hidden="true">·</span><span>{{ $row['phone'] }}</span>@endif
                                        @if ($row['badge'])<x-ui.partner :label="$row['badge']->badge" :title="$row['badge']->name" :color="$row['badge']->color" size="sm" />@endif
                                        @if (! $row['photo'])<span class="inline-flex h-5 items-center rounded-full bg-warning-soft px-2 text-[11px] font-bold text-warning">{{ $l('no_photo') }}</span>@endif
                                    </span>
                                </span>
                            </a>
                            <span class="min-w-0 flex-1 pl-8 md:pl-0">
                                @if ($row['archived'])
                                    <span class="inline-flex h-6 items-center gap-1.5 rounded-full bg-surface-sunken px-2.5 text-[12px] font-bold text-ink-muted"><x-ui.icon name="archive" :size="13" />{{ $l('state.archived') }}</span>
                                @else
                                    <span class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-bold {{ $tones[$status->tone] }}"><span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $status->label }}</span>
                                    @if ($status->detail)<span class="mt-0.5 block truncate text-[13px] text-ink-muted">{{ $status->detail }}</span>@endif
                                @endif
                            </span>
                            <span class="hidden text-sm md:block">
                                <span class="block first-letter:uppercase">{{ $row['since'] }}</span>
                                @if ($row['branch'])<span class="block truncate text-[13px] text-ink-muted">{{ $row['branch'] }}</span>@endif
                            </span>
                            <span class="relative z-10 ml-auto flex items-center justify-end gap-1.5">
                                @if ($row['renew'])
                                    <a href="{{ $row['renew'] }}" wire:navigate class="ng-press inline-flex h-10 items-center rounded-sm bg-chrome px-3.5 text-sm font-bold text-on-chrome hover:bg-[#3a3a37]">{{ $l('renew') }}</a>
                                @endif
                                @if ($row['remind'])
                                    <a href="{{ $row['remind'] }}" target="_blank" rel="noopener" class="{{ $icon }} border border-line-control bg-surface hover:border-ink hover:bg-surface-sunken" aria-label="{{ $l('remind', ['name' => $row['name']]) }}" title="{{ $l('remind', ['name' => $row['name']]) }}">
                                        <x-ui.icon name="message-circle" :size="18" />
                                    </a>
                                @endif
                                @if (! $row['renew'] && ! $row['remind'])
                                    <span class="{{ $icon }} text-ink-muted" aria-hidden="true"><x-ui.icon name="chevron-right" :size="20" /></span>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($clients->hasPages())
                <div class="border-t border-line px-4 py-3">{{ $clients->links() }}</div>
            @endif
        @elseif ($pre === [])
            <p class="px-5 py-12 text-center text-ink-muted">{{ $l('pre_none') }}</p>
        @endif
    </section>

    {{-- Barre de sélection : ce qu'on fait pour plusieurs clients d'un coup. --}}
    @if ($selectable)
        <div x-show="sel.length > 0" x-cloak x-transition.opacity.duration.150ms role="region" aria-label="{{ $l('bulk.label') }}"
             class="sticky bottom-4 z-20 flex flex-wrap items-center gap-2.5 rounded-lg bg-chrome py-2.5 pr-3 pl-5 text-on-chrome shadow-[0_18px_40px_-18px_rgba(0,0,0,.6)]">
            <p class="flex-[1_1_9rem] text-[15px] font-extrabold" x-text="sel.length === 1 ? @js($l('bulk.one')) : @js($l('bulk.many')).replace(':count', sel.length)"></p>
            <button type="button" wire:click="compose" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-white/30 px-3.5 text-sm font-semibold hover:bg-white/10">
                <x-ui.icon name="message-circle" :size="18" />{{ $l('bulk.message') }}
            </button>
            <a x-bind:href="@js(route('clients.cards')) + '?c=' + sel.join(',')" wire:navigate class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-white/30 px-3.5 text-sm font-semibold hover:bg-white/10">
                <x-ui.icon name="id-card" :size="18" />{{ $l('bulk.cards') }}
            </a>
            @if ($tags->isNotEmpty())
                <div class="relative" x-data="{ open: false }" x-on:keydown.escape="open = false" x-on:click.outside="open = false">
                    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="true" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-white/30 px-3.5 text-sm font-semibold hover:bg-white/10">
                        <x-ui.icon name="tag" :size="18" />{{ $l('bulk.tag') }}<x-ui.icon name="chevron-down" :size="16" />
                    </button>
                    <div x-show="open" x-cloak x-transition.origin.bottom class="absolute bottom-full left-0 mb-2 w-72 rounded-md border border-line bg-surface p-1.5 text-ink shadow-xl">
                        @foreach ($tags as $tag)
                            <div wire:key="bulk-tag-{{ $tag->public_id }}" class="flex items-center gap-1 rounded-sm px-2 py-1 hover:bg-surface-sunken">
                                <span class="flex min-w-0 flex-1 items-center gap-2 text-[15px] font-semibold"><x-ui.icon name="tag" :size="15" class="text-ink-muted" /><span class="truncate">{{ $tag->name->in() }}</span></span>
                                <button type="button" wire:click="tagSelected('{{ $tag->public_id }}', true)" x-on:click="open = false" class="ng-press inline-flex h-9 items-center gap-1 rounded-sm px-2.5 text-sm font-bold hover:bg-surface" aria-label="{{ $l('bulk.add_tag', ['tag' => $tag->name->in()]) }}"><x-ui.icon name="plus" :size="15" />{{ $l('bulk.add') }}</button>
                                <button type="button" wire:click="tagSelected('{{ $tag->public_id }}', false)" x-on:click="open = false" class="ng-press inline-flex size-9 items-center justify-center rounded-sm text-ink-muted hover:bg-surface hover:text-danger" aria-label="{{ $l('bulk.remove_tag', ['tag' => $tag->name->in()]) }}" title="{{ $l('bulk.remove_tag', ['tag' => $tag->name->in()]) }}"><x-ui.icon name="x" :size="16" /></button>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
            <button type="button" x-on:click="sel = []" class="ng-press inline-flex h-11 items-center rounded-sm px-3.5 text-sm font-bold text-brand hover:bg-white/10">{{ $l('bulk.cancel') }}</button>
        </div>
    @endif

    {{-- Message WhatsApp : un lien par client, prénom compris, à ouvrir un par un. --}}
    @if ($message !== null)
        <div class="fixed inset-0 z-40 flex items-end justify-center bg-scrim p-0 sm:items-center sm:p-6" x-on:keydown.escape.window="$wire.closeMessage()" role="dialog" aria-modal="true" aria-labelledby="wa-title">
            <div class="flex max-h-[92vh] w-full max-w-2xl flex-col overflow-hidden rounded-t-lg bg-surface shadow-2xl sm:rounded-lg" x-data="{ sent: [] }" x-trap.noscroll="true">
                <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
                    <div>
                        <h2 id="wa-title" class="text-xl font-extrabold">{{ $l('bulk.message_title') }}</h2>
                        <p class="mt-0.5 text-[13px] text-ink-muted">{{ $l('bulk.message_hint', ['token' => __('clients::clients.list.bulk.token')]) }}</p>
                    </div>
                    <button type="button" wire:click="closeMessage" class="{{ $icon }} hover:bg-surface-sunken" aria-label="{{ $l('bulk.close') }}"><x-ui.icon name="x" :size="20" /></button>
                </div>
                <div class="grid gap-4 overflow-y-auto px-5 py-4">
                    <label class="grid gap-1.5">
                        <span class="text-sm font-semibold">{{ $l('bulk.message_label') }}</span>
                        <textarea wire:model.live.debounce.400ms="message" rows="4" maxlength="1000" class="w-full rounded-sm border border-line-control bg-surface px-3.5 py-3 text-base leading-relaxed"></textarea>
                    </label>
                    @if (count($selected) > \App\Modules\Clients\Livewire\ClientList::MAX_MESSAGES)
                        <p class="rounded-sm bg-warning-soft px-3.5 py-2.5 text-sm font-semibold text-warning">{{ $l('bulk.too_many', ['max' => \App\Modules\Clients\Livewire\ClientList::MAX_MESSAGES]) }}</p>
                    @endif
                    <ul class="divide-y divide-line rounded-md border border-line">
                        @foreach ($messages as $m)
                            <li wire:key="wa-{{ $m['id'] }}" class="flex items-center gap-3 px-3.5 py-2.5">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-bold">{{ $m['name'] }}</span>
                                    <span class="block truncate text-[13px] text-ink-muted">{{ $m['phone'] !== '' ? $m['phone'] : $l('bulk.no_phone') }}</span>
                                </span>
                                @if ($m['link'])
                                    <a href="{{ $m['link'] }}" target="_blank" rel="noopener" x-on:click="sent.includes(@js($m['id'])) || sent.push(@js($m['id']))"
                                       class="ng-press inline-flex h-10 items-center gap-2 rounded-sm border px-3.5 text-sm font-bold"
                                       x-bind:class="sent.includes(@js($m['id'])) ? 'border-success bg-success-soft text-success' : 'border-line-control bg-surface hover:border-ink'">
                                        <span x-show="! sent.includes(@js($m['id']))" class="inline-flex items-center gap-2"><x-ui.icon name="message-circle" :size="17" />{{ $l('bulk.open') }}</span>
                                        <span x-show="sent.includes(@js($m['id']))" x-cloak class="inline-flex items-center gap-2"><x-ui.icon name="check" :size="17" />{{ $l('bulk.opened') }}</span>
                                    </a>
                                @else
                                    <span class="text-[13px] font-semibold text-ink-muted">{{ $l('bulk.no_link') }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="flex items-center justify-between gap-3 border-t border-line bg-surface-sunken/50 px-5 py-3 text-[13px] text-ink-muted">
                    <span x-text="@js($l('bulk.progress')).replace(':done', sent.length).replace(':total', @js(count(array_filter($messages, fn ($m) => $m['link'] !== null))))"></span>
                    <x-ui.button variant="ghost" wire:click="closeMessage">{{ $l('bulk.done') }}</x-ui.button>
                </div>
            </div>
        </div>
    @endif
</div>
