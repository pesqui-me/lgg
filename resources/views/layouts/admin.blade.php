<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-ground font-sans text-ink" x-data="{ menu: false }">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-sm focus:bg-surface focus:px-4 focus:py-2">{{ __('ui.skip_to_content') }}</a>

    <header class="sticky top-0 z-30 flex h-14 items-center gap-3 border-b border-line bg-surface px-4">
        <button type="button" class="rounded-sm p-2 md:hidden" x-on:click="menu = !menu" :aria-expanded="menu" aria-controls="navigation">
            <span class="sr-only">{{ __('ui.menu') }}</span>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <a href="{{ route('admin.home') }}" class="flex min-w-0 items-center text-lg font-black italic tracking-tight ng-condensed">
            @if ($brand->logoUrl)
                <img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="h-8 max-w-[9rem] object-contain">
            @else
                <span class="truncate">{{ $brand->name }}</span>
            @endif
        </a>
        <div class="ml-auto flex min-w-0 items-center gap-1 sm:gap-2">
            <livewire:identity.branch-switcher />
            <livewire:notifications.bell />
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-ui.button variant="ghost" type="submit" class="h-9 px-2 text-sm sm:px-3" :title="__('ui.logout')">
                    <svg class="sm:hidden" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
                    <span class="max-sm:sr-only">{{ __('ui.logout') }}</span>
                </x-ui.button>
            </form>
        </div>
    </header>

    <div class="mx-auto flex max-w-[1280px]">
        <nav id="navigation" class="fixed inset-y-14 left-0 z-30 w-60 border-r border-line bg-surface p-3 md:sticky md:top-14 md:block md:h-[calc(100dvh-3.5rem)]"
             :class="menu ? 'block' : 'hidden md:block'" aria-label="{{ __('ui.menu') }}">
            <ul class="grid gap-1">
                <li><a href="{{ route('admin.home') }}" @class(['block rounded-sm px-3 py-2 text-[15px] font-medium hover:bg-surface-sunken', 'bg-brand-soft text-brand-ink' => request()->routeIs('admin.home')])>{{ __('ui.nav.home') }}</a></li>
                <li><a href="{{ route('notifications.inbox') }}" @class(['block rounded-sm px-3 py-2 text-[15px] font-medium hover:bg-surface-sunken', 'bg-brand-soft text-brand-ink' => request()->routeIs('notifications.inbox')])>{{ __('ui.nav.notifications') }}</a></li>
                <li><a href="{{ route('notifications.preferences') }}" @class(['block rounded-sm px-3 py-2 text-[15px] font-medium hover:bg-surface-sunken', 'bg-brand-soft text-brand-ink' => request()->routeIs('notifications.preferences')])>{{ __('notifications::notifications.preferences.title') }}</a></li>
                @if (\Illuminate\Support\Facades\Gate::any(['catalog.manage_offers', 'catalog.manage_branch_prices']))
                    <li><a href="{{ route('catalog.offers') }}" @class(['block rounded-sm px-3 py-2 text-[15px] font-medium hover:bg-surface-sunken', 'bg-brand-soft text-brand-ink' => request()->routeIs('catalog.*')])>{{ __('catalog::catalog.nav') }}</a></li>
                @endif
                @can('clients.view')
                    <li><a href="{{ route('clients.index') }}" @class(['block rounded-sm px-3 py-2 text-[15px] font-medium hover:bg-surface-sunken', 'bg-brand-soft text-brand-ink' => request()->routeIs('clients.*')])>{{ __('clients::clients.nav') }}</a></li>
                @endcan
                @can('sales.view')
                    <li><a href="{{ route('sales.index') }}" @class(['block rounded-sm px-3 py-2 text-[15px] font-medium hover:bg-surface-sunken', 'bg-brand-soft text-brand-ink' => request()->routeIs('sales.*')])>{{ __('sales::sales.nav') }}</a></li>
                @endcan
                @can('site.view_orders')
                    <li><a href="{{ route('site.orders') }}" @class(['block rounded-sm px-3 py-2 text-[15px] font-medium hover:bg-surface-sunken', 'bg-brand-soft text-brand-ink' => request()->routeIs('site.orders')])>{{ __('site::site.orders.nav') }}</a></li>
                @endcan
                @can('site.manage')
                    <li><a href="{{ route('site.studio') }}" @class(['block rounded-sm px-3 py-2 text-[15px] font-medium hover:bg-surface-sunken', 'bg-brand-soft text-brand-ink' => request()->routeIs('site.studio')])>{{ __('site::site.studio.nav') }}</a></li>
                @endcan
                @can('payments.manage_providers')
                    <li><a href="{{ route('payments.settings') }}" @class(['block rounded-sm px-3 py-2 text-[15px] font-medium hover:bg-surface-sunken', 'bg-brand-soft text-brand-ink' => request()->routeIs('payments.settings')])>{{ __('payments::payments.settings.nav') }}</a></li>
                @endcan
                @can('organization.manage_settings')
                    <li><a href="{{ route('organization.profile') }}" @class(['block rounded-sm px-3 py-2 text-[15px] font-medium hover:bg-surface-sunken', 'bg-brand-soft text-brand-ink' => request()->routeIs('organization.profile')])>{{ __('organization::organization.profile.nav') }}</a></li>
                @endcan
                @if (\Illuminate\Support\Facades\Gate::any(['notifications.manage_rules', 'notifications.manage_branch_rules']))
                    <li><a href="{{ route('notifications.rules') }}" @class(['block rounded-sm px-3 py-2 text-[15px] font-medium hover:bg-surface-sunken', 'bg-brand-soft text-brand-ink' => request()->routeIs('notifications.rules')])>{{ __('notifications::notifications.rules.title') }}</a></li>
                @endif
            </ul>
        </nav>

        <main id="contenu" class="min-w-0 flex-1 p-4 sm:p-6 lg:p-8">
            {{ $slot }}
        </main>
    </div>
    @livewireScripts
</body>
</html>
