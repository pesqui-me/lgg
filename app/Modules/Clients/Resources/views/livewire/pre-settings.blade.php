{{-- Réglages › Pré-inscription par QR code (direction). --}}
@php($s = fn (string $key, array $replace = []): string => __('clients::clients.pre_settings.'.$key, $replace))
<div class="grid max-w-[880px] gap-6">
    <header class="grid gap-1">
        <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ $s('title') }}</h1>
        <p class="max-w-[62ch] text-ink-muted">{{ $s('intro') }}</p>
    </header>

    @if ($notice !== '')
        <p role="status" wire:key="notice-{{ md5($notice) }}" class="flex items-center gap-2 rounded-sm border border-line bg-surface px-4 py-3 text-[15px] font-semibold">
            <x-ui.icon name="check" :size="18" :stroke="2" class="text-success" />{{ $notice }}
        </p>
    @endif

    @forelse ($rows as $row)
        <section wire:key="pre-branch-{{ $row['branch']->id }}" aria-labelledby="pre-branch-{{ $row['branch']->id }}"
                 class="grid gap-5 rounded-md border border-line bg-surface p-4 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="grid gap-1">
                    <h2 id="pre-branch-{{ $row['branch']->id }}" class="text-xl font-bold leading-tight">{{ $row['branch']->name }}</h2>
                    <p class="text-[15px] text-ink-muted">{{ $row['open'] ? $s('open_hint') : $s('closed_hint') }}</p>
                </div>
                <button type="button" role="switch" aria-checked="{{ $row['open'] ? 'true' : 'false' }}"
                        wire:click="toggle({{ $row['branch']->id }})" wire:loading.attr="disabled" wire:target="toggle({{ $row['branch']->id }})"
                        class="ng-press inline-flex h-11 items-center gap-3 rounded-full border border-line-control bg-surface py-1 pl-1 pr-4 text-[15px] font-bold disabled:cursor-progress">
                    <span aria-hidden="true" class="relative h-8 w-14 rounded-full transition-colors {{ $row['open'] ? 'bg-success' : 'bg-surface-sunken' }}">
                        <span class="absolute top-1 size-6 rounded-full bg-surface shadow-float transition-[left] {{ $row['open'] ? 'left-7' : 'left-1' }}"></span>
                    </span>
                    {{ $row['open'] ? $s('open') : $s('closed') }}
                </button>
            </div>

            <div class="grid gap-5 sm:grid-cols-[auto_1fr] sm:items-start {{ $row['open'] ? '' : 'opacity-55' }}">
                <div wire:ignore x-data x-init="ngQrInto($el, @js($row['url']))" role="img" aria-label="{{ $s('qr_label', ['branch' => $row['branch']->name]) }}"
                     class="size-40 rounded-sm border border-line bg-[#fff] p-2 [&>svg]:size-full"></div>

                <div class="grid gap-4">
                    <div class="grid gap-1.5" x-data="{ copied: false }">
                        <p class="text-sm font-semibold">{{ $s('link') }}</p>
                        <div class="flex min-w-0 gap-2">
                            <code class="flex min-w-0 flex-1 items-center overflow-x-auto whitespace-nowrap rounded-sm bg-surface-sunken px-3 text-[15px]">{{ $row['url'] }}</code>
                            <button type="button" x-on:click="navigator.clipboard.writeText(@js($row['url'])).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                                    class="ng-press inline-flex h-11 shrink-0 items-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-[15px] font-semibold hover:bg-surface-sunken">
                                <x-ui.icon name="copy" :size="18" x-show="!copied" /><x-ui.icon name="check" :size="18" :stroke="2" class="text-success" x-show="copied" x-cloak />
                                <span x-text="copied ? @js($s('copied')) : @js($s('copy'))">{{ $s('copy') }}</span>
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2.5">
                        <a href="{{ $row['poster'] }}" target="_blank" rel="noopener"
                           class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-chrome px-4 text-[15px] font-semibold text-on-chrome hover:bg-[#3a3a37]">
                            <x-ui.icon name="printer" :size="18" />{{ $s('poster') }}
                        </a>
                        @if ($row['open'])
                            <a href="{{ $row['url'] }}" target="_blank" rel="noopener"
                               class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-[15px] font-semibold hover:bg-surface-sunken">
                                <x-ui.icon name="smartphone" :size="18" />{{ $s('try') }}
                            </a>
                        @endif
                    </div>

                    <p class="flex items-center gap-2 text-[15px] {{ $row['waiting'] > 0 ? 'font-semibold' : 'text-ink-muted' }}">
                        <x-ui.icon name="user-plus" :size="18" />
                        {{ trans_choice('clients::clients.pre_settings.waiting', $row['waiting'], ['count' => $row['waiting']]) }}
                    </p>
                </div>
            </div>
        </section>
    @empty
        <p class="rounded-md border border-line bg-surface p-6 text-ink-muted">{{ $s('no_branch') }}</p>
    @endforelse

    <p class="max-w-[62ch] text-sm text-ink-muted">{{ $s('privacy') }}</p>
</div>
