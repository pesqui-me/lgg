@inject('shell', \App\Modules\Shell\View\Shell::class)
@php
    $mainEntries = $shell->main();
    $settingsEntries = $shell->settings();
    $person = $shell->person();
    $station = $shell->station();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @include('shell::partials.app-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-ground font-sans text-ink" x-data="{ menu: false }" x-on:keydown.escape.window="menu = false">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-sm focus:bg-surface focus:px-4 focus:py-2">{{ __('ui.skip_to_content') }}</a>

    <div class="lg:flex">
        {{-- Voile derrière le menu ouvert sur téléphone et tablette. --}}
        <div x-cloak x-show="menu" x-transition.opacity.duration.150ms x-on:click="menu = false" class="fixed inset-0 z-40 bg-scrim lg:hidden" aria-hidden="true"></div>

        <nav id="navigation" aria-label="{{ __('ui.menu') }}"
             class="fixed inset-y-0 left-0 z-50 flex w-[248px] -translate-x-full flex-col gap-6 overflow-y-auto bg-chrome px-3.5 py-5 text-on-chrome transition-transform duration-200 ease-[var(--ease-out-ng)] lg:sticky lg:top-0 lg:z-auto lg:h-dvh lg:w-[232px] lg:shrink-0 lg:translate-x-0"
             x-bind:style="menu ? 'translate: 0 0' : ''">
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.home') }}" class="flex h-11 min-w-0 flex-1 items-center rounded-sm">
                    @if ($brand->logoUrl)
                        {{-- Le logo reste lisible sur le menu sombre : il est posé sur une pastille claire. --}}
                        <span class="flex h-11 max-w-full items-center rounded-sm bg-surface px-2.5"><img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="h-8 max-w-[10rem] object-contain"></span>
                    @else
                        <span class="truncate text-xl font-black italic tracking-tight ng-condensed">{{ $brand->name }}</span>
                    @endif
                </a>
                <button type="button" class="ng-press flex size-11 items-center justify-center rounded-sm text-on-chrome-muted hover:bg-on-chrome/8 hover:text-on-chrome lg:hidden" x-on:click="menu = false">
                    <span class="sr-only">{{ __('shell::shell.menu.close') }}</span>
                    <x-ui.icon name="x" />
                </button>
            </div>

            <livewire:identity.branch-switcher variant="chrome" />

            <ul class="grid gap-0.5">
                @foreach ($mainEntries as $entry)
                    <li>
                        <a href="{{ $entry->url }}" @if ($entry->active) aria-current="page" @endif
                           @class([
                               'ng-press relative flex h-11 items-center gap-3 rounded-sm px-3 text-[15px]',
                               'bg-brand/15 font-bold text-on-chrome' => $entry->active,
                               'font-semibold text-on-chrome-muted hover:bg-on-chrome/8 hover:text-on-chrome' => ! $entry->active,
                           ])>
                            @if ($entry->active)
                                <span class="ng-trait absolute -left-0.5 top-2.5 h-6 w-1 bg-brand" aria-hidden="true"></span>
                            @endif
                            <x-ui.icon :name="$entry->icon" @class(['text-brand' => $entry->active]) />
                            <span class="min-w-0 flex-1 truncate">{{ $entry->label }}</span>
                            @if ($entry->badge)
                                <span class="inline-flex h-[22px] min-w-[22px] items-center justify-center rounded-full bg-brand px-1.5 text-xs font-extrabold text-on-brand ng-tabular">{{ $entry->badge > 99 ? '99+' : $entry->badge }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>

            <div class="mt-auto grid gap-2.5">
                {{-- Installer l'application : proposé seulement quand le navigateur le permet (ou sur iPhone/iPad). --}}
                <div x-data="{ state: window.ngInstallState ? window.ngInstallState() : 'none', help: false }"
                     x-on:ng-installable.window="state = window.ngInstallState()"
                     x-cloak x-show="state === 'prompt' || state === 'ios'">
                    <button type="button" x-on:click="state === 'ios' ? (help = ! help) : window.ngInstall()" x-bind:aria-expanded="state === 'ios' ? help : null"
                            class="ng-press flex h-11 w-full items-center gap-3 rounded-sm px-3 text-[15px] font-semibold text-on-chrome-muted hover:bg-on-chrome/8 hover:text-on-chrome">
                        <x-ui.icon name="download" />{{ __('shell::shell.app.install') }}
                    </button>
                    <p x-show="help" x-transition.opacity.duration.100ms class="mx-1 mt-1 rounded-sm bg-on-chrome/8 p-3 text-sm text-on-chrome">
                        {{ __('shell::shell.app.ios_before') }} <x-ui.icon name="share" :size="16" class="inline align-[-2px]" /> {{ __('shell::shell.app.ios_after') }}
                    </p>
                </div>
                @if ($settingsEntries !== [])
                    <a href="{{ route('settings.index') }}" @if ($shell->settingsActive()) aria-current="page" @endif
                       @class([
                           'ng-press relative flex h-11 items-center gap-3 rounded-sm px-3 text-[15px]',
                           'bg-brand/15 font-bold text-on-chrome' => $shell->settingsActive(),
                           'font-semibold text-on-chrome-muted hover:bg-on-chrome/8 hover:text-on-chrome' => ! $shell->settingsActive(),
                       ])>
                        @if ($shell->settingsActive())
                            <span class="ng-trait absolute -left-0.5 top-2.5 h-6 w-1 bg-brand" aria-hidden="true"></span>
                        @endif
                        <x-ui.icon name="sliders-horizontal" @class(['text-brand' => $shell->settingsActive()]) />
                        {{ __('shell::shell.nav.settings') }}
                    </a>
                @endif

                @if ($person)
                    <div class="flex items-center gap-1 border-t border-on-chrome/12 pt-3">
                        <a href="{{ route('account.show') }}" @if (request()->routeIs('account.show')) aria-current="page" @endif
                           class="ng-press flex min-w-0 flex-1 items-center gap-2.5 rounded-sm p-1 hover:bg-on-chrome/8"
                           title="{{ __('identity::station.account.nav') }}">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand text-[13px] font-extrabold text-on-brand" aria-hidden="true">{{ $person['initials'] }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-bold">{{ $person['name'] }}</span>
                                <span class="block truncate text-xs text-on-chrome-subtle">{{ $person['role'] !== '' ? $person['role'] : __('identity::station.account.nav') }}</span>
                            </span>
                        </a>
                        @if ($station)
                            <form method="POST" action="{{ route('station.lock_now') }}">
                                @csrf
                                <button type="submit" class="ng-press flex size-11 items-center justify-center rounded-sm text-on-chrome-muted hover:bg-on-chrome/8 hover:text-on-chrome" title="{{ __('identity::station.shell.lock') }}">
                                    <span class="sr-only">{{ __('identity::station.shell.lock') }}</span>
                                    <x-ui.icon name="lock" />
                                </button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="ng-press flex size-11 items-center justify-center rounded-sm text-on-chrome-muted hover:bg-on-chrome/8 hover:text-on-chrome" title="{{ __('shell::shell.user.logout') }}">
                                    <span class="sr-only">{{ __('shell::shell.user.logout') }}</span>
                                    <x-ui.icon name="log-out" />
                                </button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        </nav>

        <div class="min-w-0 flex-1">
            <header class="sticky top-0 z-30 flex h-14 items-center gap-2 border-b border-line bg-surface px-3 sm:px-4 lg:h-16 lg:px-7">
                <button type="button" class="ng-press flex size-11 items-center justify-center rounded-sm hover:bg-surface-sunken lg:hidden" x-on:click="menu = true" x-bind:aria-expanded="menu" aria-controls="navigation">
                    <span class="sr-only">{{ __('shell::shell.menu.open') }}</span>
                    <x-ui.icon name="menu" />
                </button>
                <a href="{{ route('admin.home') }}" class="min-w-0 truncate text-lg font-black italic tracking-tight ng-condensed lg:hidden">{{ $brand->name }}</a>
                <p class="hidden min-w-0 shrink truncate text-sm text-ink-muted xl:block">{{ $shell->context() }}</p>
                {{-- Barre de commande : Ctrl+K partout, la loupe sur téléphone. --}}
                <button type="button" x-on:click="$dispatch('ng-command')"
                        class="ng-press mx-auto hidden h-11 min-w-0 max-w-[520px] flex-1 items-center gap-2.5 rounded-sm border border-line bg-ground pl-3.5 pr-2 text-left text-[15px] text-ink-muted hover:border-line-control sm:flex">
                    <x-ui.icon name="search" :size="18" />
                    <span class="min-w-0 flex-1 truncate">{{ __('shell::shell.command.placeholder') }}</span>
                    @include('shell::partials.keys', ['keys' => ['mod', 'k'], 'class' => 'hidden md:inline-flex'])
                </button>
                <div class="ml-auto flex items-center gap-1 sm:ml-0">
                    <button type="button" x-on:click="$dispatch('ng-command')" class="ng-press flex size-11 items-center justify-center rounded-sm hover:bg-surface-sunken sm:hidden">
                        <span class="sr-only">{{ __('shell::shell.command.open') }}</span>
                        <x-ui.icon name="search" />
                    </button>
                    @if ($station)
                        {{-- Poste partagé : verrouillage d'un geste, et tout seul après quelques minutes sans activité. --}}
                        <form method="POST" action="{{ route('station.lock_now') }}" class="flex items-center gap-2"
                              x-data="{ limit: {{ $station->lockSeconds }} }"
                              x-init="setInterval(() => { if (window.ngIdleSeconds && window.ngIdleSeconds() >= limit) { $refs.idle.value = '1'; $el.submit() } }, 5000)">
                            @csrf
                            <input type="hidden" name="idle" value="0" x-ref="idle">
                            <span class="hidden items-center gap-1.5 rounded-full bg-surface-sunken px-2.5 py-1 text-xs font-bold text-ink-muted xl:inline-flex">
                                <x-ui.icon name="monitor-smartphone" :size="14" :stroke="2" />{{ __('identity::station.shell.badge') }} · {{ $station->name }}
                            </span>
                            <button type="submit" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-chrome px-3.5 text-sm font-semibold text-on-chrome hover:bg-[#3a3a37]">
                                <x-ui.icon name="lock" :size="18" />{{ __('identity::station.shell.lock') }}
                            </button>
                        </form>
                    @endif
                    <livewire:notifications.bell />
                    @can('clients.view')
                        {{-- Scanner à la caméra ; la douchette, elle, marche sur tous les écrans sans rien ouvrir. --}}
                        <button type="button" x-on:click="$dispatch('ng-scan-camera')"
                                class="ng-press ml-1 inline-flex h-11 items-center justify-center gap-2 rounded-sm bg-brand px-3 text-[15px] font-bold text-on-brand hover:bg-brand-strong sm:px-4"
                                title="{{ __('shell::shell.scan.button_hint') }}">
                            <x-ui.icon name="camera" :size="20" /><span class="sr-only sm:not-sr-only">{{ __('shell::shell.scan.button') }}</span>
                        </button>
                    @endcan
                </div>
            </header>

            <main id="contenu" class="mx-auto w-full max-w-[1200px] p-4 sm:p-6 lg:px-7 lg:py-6">
                {{ $slot }}
            </main>
        </div>
    </div>
    <livewire:shell.command-bar />
    @can('clients.view')
        <livewire:shell.scan />
    @endcan
    @livewireScripts
</body>
</html>
