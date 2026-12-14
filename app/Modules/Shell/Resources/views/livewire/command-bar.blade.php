@php
    $toneClass = fn (string $tone): string => match ($tone) {
        'success' => 'text-success',
        'warning' => 'text-warning',
        'danger' => 'text-danger',
        default => 'text-ink-muted',
    };
    $index = 0;
    $count = array_sum(array_map(fn ($g) => count($g->items), $groups));
@endphp
{{-- Barre de commande (Ctrl+K, ⌘K ou la loupe) et aide des raccourcis (touche « ? »). --}}
<div x-data="{
        open: false,
        help: false,
        active: 0,
        shortcuts: @js(array_map(fn ($s) => ['key' => $s->key, 'url' => $s->url], $shortcuts)),
        show(term = '') {
            this.help = false;
            this.open = true;
            this.active = 0;
            if ($wire.term !== term) { $wire.$set('term', term) }
            $nextTick(() => { $refs.input.focus(); $refs.input.select() });
        },
        hide() { this.open = false },
        items() { return [...$refs.list.querySelectorAll('[data-command-item]')] },
        move(step) {
            const items = this.items();
            if (! items.length) return;
            this.active = (this.active + step + items.length) % items.length;
            items[this.active].scrollIntoView({ block: 'nearest' });
        },
        choose() {
            const item = this.items()[this.active];
            if (item) this.go(item.getAttribute('href'));
        },
        go(url) {
            this.hide();
            this.help = false;
            window.Livewire.navigate(url);
        },
        key(e) {
            const mod = e.ctrlKey || e.metaKey;
            const key = (e.key || '').toLowerCase();
            if (mod && ! e.shiftKey && ! e.altKey && key === 'k') {
                e.preventDefault();
                this.open ? this.hide() : this.show('');
                return;
            }
            if (key === 'escape') {
                if (this.help) { this.help = false } else if (this.open) { this.hide() }
                return;
            }
            if (this.open) {
                // Dans la barre, le raccourci vise d'abord la ligne qui le porte (« Vendre à Awa »).
                if (mod && e.shiftKey && ! e.altKey) {
                    const item = this.items().find((el) => el.dataset.shortcut === key);
                    if (item) { e.preventDefault(); this.go(item.getAttribute('href')) }
                }
                return;
            }
            const typing = e.target.closest && e.target.closest('input, textarea, select, [contenteditable=true]');
            if (! mod && ! e.altKey && e.key === '?' && ! typing) {
                e.preventDefault();
                this.help = true;
                return;
            }
            if (mod && e.shiftKey && ! e.altKey) {
                const shortcut = this.shortcuts.find((s) => s.key === key);
                if (shortcut) { e.preventDefault(); this.go(shortcut.url) }
            }
        },
     }"
     x-on:keydown.window="key($event)"
     x-on:ng-command.window="show($event.detail?.term ?? '')"
     x-on:ng-scan.window="if (open) { hide(); $wire.$set('term', '') }"
     x-on:ng-shortcuts.window="hide(); help = true">

    {{-- La barre --}}
    <div x-cloak x-show="open" x-transition.opacity.duration.100ms
         class="fixed inset-0 z-[70] flex items-start justify-center bg-scrim px-2 pt-2 sm:px-4 sm:pt-[12vh]">
        <div class="absolute inset-0" aria-hidden="true" x-on:click="hide()"></div>
        <div role="dialog" aria-modal="true" aria-label="{{ __('shell::shell.command.label') }}" x-trap.noscroll="open"
             class="relative flex max-h-[calc(100dvh-1rem)] w-full max-w-[620px] flex-col overflow-hidden rounded-md bg-surface shadow-float sm:max-h-[70vh]"
             x-show="open" x-transition:enter="transition duration-150 ease-[var(--ease-out-ng)]" x-transition:enter-start="-translate-y-1 opacity-0 sm:scale-[.98]">
            <div class="flex h-14 shrink-0 items-center gap-2.5 border-b border-line px-4">
                <x-ui.icon name="search" :size="20" class="text-ink-muted" />
                <label for="command-input" class="sr-only">{{ __('shell::shell.command.input_label') }}</label>
                <input id="command-input" x-ref="input" type="text" autocomplete="off" autocapitalize="off" spellcheck="false"
                       role="combobox" aria-expanded="true" aria-controls="command-list" aria-autocomplete="list"
                       x-bind:aria-activedescendant="'command-item-' + active"
                       wire:model.live.debounce.150ms="term"
                       x-on:input="active = 0"
                       x-on:keydown.arrow-down.prevent="move(1)"
                       x-on:keydown.arrow-up.prevent="move(-1)"
                       x-on:keydown.enter.prevent="choose()"
                       placeholder="{{ __('shell::shell.command.placeholder') }}"
                       class="h-full min-w-0 flex-1 bg-transparent text-[17px] text-ink placeholder:text-ink-muted focus:outline-none sm:text-lg">
                <span wire:loading.delay.short wire:target="term" class="size-4 shrink-0 animate-spin rounded-full border-2 border-line border-t-brand" aria-hidden="true"></span>
                <button type="button" x-on:click="hide()" class="ng-press inline-flex h-9 shrink-0 items-center rounded-xs border border-line px-2 text-xs font-semibold text-ink-muted hover:bg-surface-sunken">
                    <span class="sm:hidden">{{ __('shell::shell.command.close') }}</span>
                    <kbd class="hidden font-sans sm:inline">{{ __('shell::shell.command.keys.esc') }}</kbd>
                </button>
            </div>

            <div id="command-list" x-ref="list" role="listbox" aria-label="{{ __('shell::shell.command.label') }}" class="min-h-0 flex-1 overflow-y-auto overscroll-contain py-1.5">
                @forelse ($groups as $group)
                    <p class="px-4 pb-1.5 pt-3 text-xs font-bold uppercase tracking-[.08em] text-ink-muted" aria-hidden="true">{{ $group->label }}</p>
                    @foreach ($group->items as $item)
                        <a href="{{ $item->url }}" wire:navigate data-command-item role="option"
                           @if ($item->shortcut !== null) data-shortcut="{{ \Illuminate\Support\Arr::last($item->shortcut) }}" @endif
                           id="command-item-{{ $index }}"
                           x-bind:aria-selected="active === {{ $index }}"
                           x-on:mousemove="active = {{ $index }}"
                           x-on:click="hide()"
                           x-bind:class="active === {{ $index }} ? 'bg-brand-soft' : ''"
                           class="flex min-h-12 items-center gap-3 px-4 py-2 text-ink">
                            @if ($item->initials !== null)
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-[13px] font-extrabold" aria-hidden="true"
                                      x-bind:class="active === {{ $index }} ? 'bg-surface text-brand-ink' : ''">{{ $item->initials }}</span>
                            @else
                                <span class="flex size-9 shrink-0 items-center justify-center" aria-hidden="true"><x-ui.icon :name="$item->icon" :size="20" /></span>
                            @endif
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold">{{ $item->title }}</span>
                                @if ($item->subtitle !== null && $item->subtitle !== '')
                                    <span @class(['block truncate text-[13px]', $toneClass($item->tone)])>{{ $item->subtitle }}</span>
                                @endif
                            </span>
                            @if ($item->shortcut !== null)
                                @include('shell::partials.keys', ['keys' => $item->shortcut, 'class' => 'hidden sm:inline-flex'])
                            @endif
                            <span class="hidden shrink-0 text-[13px] font-bold text-brand-ink sm:inline" x-show="active === {{ $index }}" x-cloak>{{ __('shell::shell.command.enter_to_open') }}</span>
                        </a>
                        @php $index++; @endphp
                    @endforeach
                @empty
                    <p class="px-4 py-8 text-center text-ink-muted">{{ __('shell::shell.command.empty', ['term' => $term]) }}</p>
                @endforelse
            </div>

            <p class="sr-only" aria-live="polite">{{ trans_choice('shell::shell.command.count', $count, ['count' => $count]) }}</p>

            <div class="hidden shrink-0 items-center gap-4 border-t border-line px-4 py-2.5 text-xs text-ink-muted sm:flex">
                <span>↑ ↓ {{ __('shell::shell.command.hint_choose') }}</span>
                <span>{{ __('shell::shell.command.keys.enter') }} {{ __('shell::shell.command.hint_open') }}</span>
                <span>{{ __('shell::shell.command.keys.esc') }} {{ __('shell::shell.command.hint_close') }}</span>
                <button type="button" x-on:click="hide(); help = true" class="ml-auto font-semibold hover:text-ink">? {{ __('shell::shell.command.help.button') }}</button>
            </div>
        </div>
    </div>

    {{-- Aide : les raccourcis --}}
    <div x-cloak x-show="help" x-transition.opacity.duration.100ms
         class="fixed inset-0 z-[70] flex items-start justify-center bg-scrim px-2 pt-2 sm:px-4 sm:pt-[12vh]">
        <div class="absolute inset-0" aria-hidden="true" x-on:click="help = false"></div>
        <div role="dialog" aria-modal="true" aria-labelledby="shortcuts-title" x-trap.noscroll="help"
             class="relative w-full max-w-[460px] overflow-hidden rounded-md bg-surface shadow-float">
            <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-3.5">
                <h2 id="shortcuts-title" class="text-[17px] font-[650]">{{ __('shell::shell.command.help.title') }}</h2>
                <button type="button" x-on:click="help = false" class="ng-press flex size-11 items-center justify-center rounded-sm text-ink-muted hover:bg-surface-sunken hover:text-ink">
                    <span class="sr-only">{{ __('shell::shell.command.close') }}</span><x-ui.icon name="x" :size="20" />
                </button>
            </div>
            <dl class="grid gap-0.5 px-5 py-3">
                @foreach ([
                    [['mod', 'k'], __('shell::shell.command.help.open_bar')],
                    [['?'], __('shell::shell.command.help.show_help')],
                    [['↑', '↓'], __('shell::shell.command.help.choose')],
                    [['enter'], __('shell::shell.command.help.open_line')],
                    [['esc'], __('shell::shell.command.help.close')],
                ] as [$keys, $label])
                    <div class="flex min-h-10 items-center justify-between gap-4">
                        <dt>{{ $label }}</dt>
                        <dd>@include('shell::partials.keys', ['keys' => $keys])</dd>
                    </div>
                @endforeach
                @foreach ($shortcuts as $shortcut)
                    <div class="flex min-h-10 items-center justify-between gap-4">
                        <dt>{{ $shortcut->label }}</dt>
                        <dd>@include('shell::partials.keys', ['keys' => ['mod', 'shift', $shortcut->key]])</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </div>
</div>
