<div class="grid gap-6">
    <div>
        <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('entitlements::entitlements.renewals.title') }}</h1>
        <p class="mt-1 max-w-[70ch] text-ink-muted">{{ __('entitlements::entitlements.renewals.intro') }}</p>
    </div>

    <div class="flex flex-wrap gap-1 rounded-sm bg-surface-sunken p-1 sm:w-fit" role="tablist">
        @foreach ($periods as $p)
            <button type="button" role="tab" aria-selected="{{ $period === $p ? 'true' : 'false' }}" wire:click="$set('period', '{{ $p }}')"
                    @class(['ng-press h-10 flex-1 rounded-xs px-4 text-sm font-semibold sm:flex-none', 'bg-surface text-ink shadow-[0_1px_2px_rgba(0,0,0,.08)]' => $period === $p, 'text-ink-muted hover:text-ink' => $period !== $p])>
                {{ __('entitlements::entitlements.renewals.periods.'.$p) }}
            </button>
        @endforeach
    </div>

    <x-ui.card flush wire:loading.class="opacity-60" class="transition-opacity">
        @if ($rows === [])
            <p class="p-6 text-ink-muted">{{ __('entitlements::entitlements.renewals.none.'.$period) }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($rows as $row)
                    <li wire:key="renewal-{{ $row['key'] }}" class="grid grid-cols-[2.5rem_minmax(0,1fr)] items-center gap-x-4 gap-y-3 px-4 py-3 sm:px-6 lg:grid-cols-[2.5rem_minmax(0,1fr)_11rem_auto]" x-data="{ copied: false }">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-sm font-bold">{{ $row['initials'] }}</span>
                        <div class="min-w-0">
                            <a href="{{ $row['client'] }}" wire:navigate class="font-semibold hover:underline">{{ $row['name'] }}</a>
                            <p class="text-sm text-ink-muted"><span class="ng-tabular">{{ $row['code'] }}</span> · {{ $row['offer'] }}</p>
                        </div>
                        <div class="col-start-2 text-sm lg:col-start-auto">
                            <x-ui.badge :tone="$row['tone']">{{ $row['when'] }}</x-ui.badge>
                            <p class="mt-1 text-ink-muted">{{ __('entitlements::entitlements.renewals.ends', ['date' => $row['date']]) }}</p>
                        </div>
                        <div class="col-span-2 flex flex-wrap items-center gap-2 lg:col-span-1 lg:justify-end">
                            @if ($row['whatsapp'])
                                <a href="{{ $row['whatsapp'] }}" target="_blank" rel="noopener" class="ng-press inline-flex h-11 min-w-44 items-center justify-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-sm font-semibold hover:bg-surface-sunken">
                                    <x-ui.icon name="message-circle" :size="18" />{{ __('entitlements::entitlements.renewals.whatsapp') }}
                                </a>
                            @else
                                <button type="button" title="{{ __('entitlements::entitlements.renewals.copy_hint') }}" class="ng-press inline-flex h-11 min-w-44 items-center justify-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-sm font-semibold hover:bg-surface-sunken"
                                        x-on:click="navigator.clipboard.writeText(@js($row['message'])).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                                    <x-ui.icon name="copy" :size="18" /><span x-text="copied ? @js(__('entitlements::entitlements.renewals.copied')) : @js(__('entitlements::entitlements.renewals.copy'))">{{ __('entitlements::entitlements.renewals.copy') }}</span>
                                </button>
                            @endif
                            @if ($row['tel'])
                                <a href="{{ $row['tel'] }}" class="ng-press inline-flex size-11 items-center justify-center rounded-sm border border-line-control bg-surface hover:bg-surface-sunken" title="{{ __('entitlements::entitlements.renewals.call', ['phone' => $row['phone']]) }}">
                                    <x-ui.icon name="phone" :size="18" /><span class="sr-only">{{ __('entitlements::entitlements.renewals.call', ['phone' => $row['phone']]) }}</span>
                                </a>
                            @endif
                            @if ($row['renew'])
                                <x-ui.button :href="$row['renew']" wire:navigate class="h-11">
                                    <x-ui.icon name="refresh-cw" :size="18" />{{ __('entitlements::entitlements.renewals.renew') }}
                                </x-ui.button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</div>
