<div class="grid max-w-[720px] gap-6">
    <header class="flex items-center gap-4">
        <span class="flex size-14 shrink-0 items-center justify-center rounded-full bg-brand text-lg font-extrabold text-on-brand" aria-hidden="true">{{ \App\Modules\Identity\Queries\StationTeam::initials($staff->name) }}</span>
        <div class="min-w-0">
            <h1 class="truncate text-[32px] font-extrabold leading-none ng-condensed">{{ $staff->name }}</h1>
            <p class="mt-1 truncate text-ink-muted">{{ $staff->email }}@if ($roles !== []) · {{ implode(', ', $roles) }}@endif</p>
        </div>
    </header>

    @if ($welcome && ! $hasPin)
        <p role="status" class="flex items-start gap-2.5 rounded-sm border border-brand/40 bg-brand-soft p-4 text-[15px] font-semibold text-brand-ink">
            <x-ui.icon name="key-round" :size="20" class="mt-px" />{{ __('identity::station.account.welcome') }}
        </p>
    @endif

    <section class="grid gap-4 rounded-md border border-line bg-surface p-4 sm:p-6" aria-labelledby="pin-title">
        <div class="flex items-start gap-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-sm bg-surface-sunken text-ink" aria-hidden="true"><x-ui.icon name="key-round" /></span>
            <div class="grid gap-1">
                <h2 id="pin-title" class="text-xl font-bold leading-tight">{{ __('identity::station.account.pin_title') }}</h2>
                <p class="text-[15px] leading-[1.45] text-ink-muted">{{ __('identity::station.account.pin_intro') }}</p>
                <p @class(['text-sm font-semibold', 'text-success' => $hasPin, 'text-ink-muted' => ! $hasPin])>
                    {{ $hasPin ? __('identity::station.account.pin_set', ['date' => $pinDate]) : __('identity::station.account.pin_none') }}
                </p>
            </div>
        </div>

        <form wire:submit="savePin" class="grid gap-3.5 sm:grid-cols-2" novalidate>
            @php
                $fields = $hasPin ? ['currentPin' => 'current_pin'] : [];
                $fields += ['newPin' => 'new_pin', 'confirmPin' => 'confirm_pin'];
            @endphp
            @foreach ($fields as $field => $label)
                <div @class(['grid content-start gap-1.5', 'sm:col-span-2' => $field === 'currentPin'])>
                    <label for="pin-{{ $field }}" class="text-sm font-semibold">{{ __('identity::station.account.'.$label) }}</label>
                    <input id="pin-{{ $field }}" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="off"
                           wire:model="{{ $field }}"
                           @error($field) aria-invalid="true" @enderror
                           @class(['h-12 rounded-sm border border-line-control bg-surface px-3.5 text-lg tracking-[.3em] text-ink ng-tabular transition-colors hover:border-ink-muted aria-invalid:border-danger', 'sm:max-w-[calc(50%-.4rem)]' => $field === 'currentPin'])>
                    @error($field)
                        <p role="alert" class="flex items-start gap-2 text-sm font-semibold text-danger"><x-ui.icon name="circle-alert" :size="18" class="mt-px" />{{ $message }}</p>
                    @else
                        @if ($field === 'currentPin')
                            <p class="text-[13px] text-ink-muted">{{ __('identity::station.account.current_pin_hint') }}</p>
                        @elseif ($field === 'newPin')
                            <p class="text-[13px] text-ink-muted">{{ __('identity::station.account.new_pin_hint') }}</p>
                        @endif
                    @enderror
                </div>
            @endforeach

            <div class="flex flex-wrap items-center gap-3 sm:col-span-2">
                <button type="submit" wire:loading.attr="disabled" wire:target="savePin"
                        class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-brand px-5 text-[15px] font-bold text-on-brand hover:bg-brand-strong disabled:cursor-progress">
                    <x-ui.icon name="loader-circle" :stroke="2" class="animate-spin" wire:loading wire:target="savePin" />
                    {{ __('identity::station.account.save') }}
                </button>
                @if ($saved)
                    <p role="status" class="flex items-center gap-2 text-sm font-semibold text-success"><x-ui.icon name="check" :size="18" :stroke="2" />{{ __('identity::station.account.saved') }}</p>
                @endif
            </div>
        </form>
    </section>

    <section class="grid gap-4 rounded-md border border-line bg-surface p-4 sm:grid-cols-[auto_minmax(0,1fr)] sm:p-6" aria-labelledby="badge-title"
             x-data x-init="window.ngQrInto && window.ngQrInto($refs.qr, @js($badge))" wire:key="badge-{{ $badge }}">
        <div x-ref="qr" class="size-[148px] rounded-sm bg-white p-2 [&>svg]:size-full" aria-hidden="true"></div>
        <div class="grid content-start gap-1.5">
            <h2 id="badge-title" class="text-xl font-bold leading-tight">{{ __('identity::station.account.badge_title') }}</h2>
            <p class="text-[15px] leading-[1.45] text-ink-muted">{{ __('identity::station.account.badge_intro') }}</p>
            <p class="text-lg font-extrabold tracking-[.12em] ng-tabular">{{ $badge }}</p>
            <div class="mt-1 flex flex-wrap items-center gap-3">
                <button type="button" wire:click="renewBadge" wire:confirm="{{ __('identity::station.account.badge_renew_confirm') }}"
                        class="ng-press inline-flex h-10 items-center gap-2 rounded-sm border border-line-control px-4 text-sm font-bold hover:border-ink">
                    <x-ui.icon name="refresh-cw" :size="16" />{{ __('identity::station.account.badge_renew') }}
                </button>
                @if ($badgeRenewed)
                    <p role="status" class="flex items-center gap-2 text-sm font-semibold text-success"><x-ui.icon name="check" :size="18" :stroke="2" />{{ __('identity::station.account.badge_renewed') }}</p>
                @endif
            </div>
        </div>
    </section>

    <a href="{{ route('notifications.preferences') }}" class="ng-press flex items-center gap-3 rounded-md border border-line bg-surface p-4 hover:border-ink-muted sm:px-6">
        <span class="flex size-10 shrink-0 items-center justify-center rounded-sm bg-surface-sunken" aria-hidden="true"><x-ui.icon name="bell" /></span>
        <span class="grid min-w-0 flex-1 gap-0.5">
            <span class="text-[17px] font-bold">{{ __('identity::station.account.notifications') }}</span>
            <span class="text-sm text-ink-muted">{{ __('identity::station.account.notifications_hint') }}</span>
        </span>
        <x-ui.icon name="chevron-right" class="text-ink-muted" />
    </a>
</div>
