<div class="grid gap-6">
    <x-slot:asideBadge>
        <span class="inline-flex items-center gap-2 rounded-full bg-[rgba(14,14,13,.6)] px-3 py-1.5 text-[13px] font-semibold">
            <x-ui.icon name="lock" :size="14" :stroke="2" />{{ __('identity::station.lock.badge', ['branch' => $branch]) }}
        </span>
    </x-slot:asideBadge>

    <x-slot:compact></x-slot:compact>

    <x-slot:aside>
        <div class="relative grid gap-3"
             x-data="{
                 now: new Date(),
                 tz: @js($timezone),
                 locale: @js(str_replace('_', '-', app()->getLocale())),
                 sep: @js(app()->getLocale() === 'fr' ? ' h ' : ':'),
                 get time() {
                     const p = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: this.tz }).formatToParts(this.now);
                     const v = (t) => p.find((x) => x.type === t)?.value ?? '';
                     return v('hour') + this.sep + v('minute');
                 },
                 get date() {
                     return new Intl.DateTimeFormat(this.locale, { weekday: 'long', day: 'numeric', month: 'long', timeZone: this.tz }).format(this.now);
                 },
             }"
             x-init="setInterval(() => now = new Date(), 15000)">
            <span aria-hidden="true" class="ng-trait block h-1.5 w-14 bg-brand"></span>
            <p class="text-[56px] font-extrabold leading-none ng-condensed ng-tabular sm:text-[72px] min-[960px]:text-[96px]" x-text="time">{{ $now->format('H') }}{{ app()->getLocale() === 'fr' ? ' h ' : ':' }}{{ $now->format('i') }}</p>
            <p class="text-lg font-semibold text-on-chrome-muted first-letter:uppercase" x-text="date">{{ $now->isoFormat('dddd D MMMM') }}</p>
        </div>

        <div class="relative hidden gap-3 text-[15px] leading-[1.45] text-on-chrome-muted min-[960px]:grid">
            <p class="flex items-start gap-2.5">
                <x-ui.icon name="clock" :size="18" class="mt-0.5 text-brand" />
                @if ($lockedTime)
                    {{ __($lockedIdle ? 'identity::station.lock.locked_idle' : 'identity::station.lock.locked_hand', ['time' => $lockedTime->format('H').(app()->getLocale() === 'fr' ? ' h ' : ':').$lockedTime->format('i'), 'minutes' => $minutes]) }}
                @else
                    {{ __('identity::station.lock.ready', ['minutes' => $minutes]) }}
                @endif
            </p>
            <p class="flex items-start gap-2.5">
                <x-ui.icon name="user" :size="18" class="mt-0.5 text-brand" />{{ __('identity::station.lock.signed') }}
            </p>
        </div>
    </x-slot:aside>

    @if ($person === null)
        <header class="grid gap-2">
            <p class="text-[13px] font-bold uppercase tracking-[.08em] text-brand-ink">{{ __('identity::station.lock.eyebrow') }}</p>
            <h1 class="text-[44px] font-extrabold leading-none ng-condensed">{{ __('identity::station.lock.title') }}</h1>
            <p class="text-base text-ink-muted">{{ __('identity::station.lock.intro') }}</p>
        </header>

        @if ($members === [])
            <div class="grid gap-1.5 rounded-sm border border-line bg-surface p-4">
                <p class="text-[15px] font-semibold">{{ __('identity::station.lock.empty_title') }}</p>
                <p class="text-sm leading-[1.45] text-ink-muted">{{ __('identity::station.lock.empty_body') }}</p>
            </div>
        @else
            <ul class="grid gap-2.5 sm:grid-cols-2" role="list">
                @foreach ($members as $member)
                    <li wire:key="m-{{ $member->id }}">
                        <button type="button" wire:click="pick({{ $member->id }})"
                                @class([
                                    'ng-press flex min-h-[72px] w-full items-center gap-3 rounded-sm border bg-surface px-3.5 py-3 text-left hover:border-ink-muted',
                                    'border-brand' => $member->isLast,
                                    'border-line' => ! $member->isLast,
                                ])>
                            <span @class([
                                'flex size-11 shrink-0 items-center justify-center rounded-full text-[15px] font-extrabold',
                                'bg-brand text-on-brand' => $member->isLast,
                                'bg-surface-sunken text-ink' => ! $member->isLast,
                            ]) aria-hidden="true">{{ $member->initials }}</span>
                            <span class="grid min-w-0 gap-0.5">
                                <span class="truncate text-base font-bold" title="{{ $member->name }}">{{ $member->shortName }}</span>
                                <span @class(['text-[13px] leading-tight', 'font-semibold text-danger' => $member->locked, 'text-ink-muted' => ! $member->locked])>
                                    @if ($member->locked)
                                        {{ __('identity::station.lock.blocked') }}
                                    @else
                                        {{ $member->role }}@if ($member->isLast) · {{ __('identity::station.lock.last') }}@endif
                                    @endif
                                </span>
                            </span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="grid gap-2">
            <a href="{{ route('login') }}" class="ng-press inline-flex h-11 items-center justify-center gap-2 rounded-sm border border-line-control bg-surface px-4 text-[15px] font-semibold hover:bg-surface-sunken">
                <x-ui.icon name="mail" :size="18" />{{ __('identity::station.lock.email') }}
            </a>
            <p class="text-center text-[13px] text-ink-muted">{{ __('identity::station.lock.forgot') }}</p>
        </div>
    @else
        <div class="grid gap-5"
             x-data="{
                 pin: '',
                 shake: false,
                 press(d) { if (this.pin.length < 6) this.pin += d },
                 back() { this.pin = this.pin.slice(0, -1) },
                 submit() { if (this.pin.length >= 4) $wire.open(this.pin) },
             }"
             x-on:station-pin-refused.window="pin = ''; shake = true; setTimeout(() => shake = false, 400)"
             x-on:keydown.window="
                 if (/^[0-9]$/.test($event.key)) { press($event.key) }
                 else if ($event.key === 'Backspace') { back() }
                 else if ($event.key === 'Enter') { submit() }
                 else if ($event.key === 'Escape') { $wire.unpick() }
             ">
            <div>
                <button type="button" wire:click="unpick" class="ng-press -ml-2 inline-flex h-11 items-center gap-1.5 rounded-sm pl-2 pr-3 text-[15px] font-semibold hover:bg-surface-sunken">
                    <x-ui.icon name="chevron-left" :size="18" />{{ __('identity::station.lock.not_me') }}
                </button>
            </div>

            <header class="grid justify-items-center gap-2 text-center">
                <span class="flex size-16 items-center justify-center rounded-full bg-brand text-xl font-extrabold text-on-brand" aria-hidden="true">{{ $person->initials }}</span>
                <h1 class="text-[36px] font-extrabold leading-none ng-condensed">
                    {{ __($evening ? 'identity::station.lock.hello_evening' : 'identity::station.lock.hello_day', ['name' => $person->firstName]) }}
                </h1>
                <p class="text-[15px] text-ink-muted">{{ __('identity::station.lock.pin_label') }}</p>
            </header>

            <div class="grid justify-items-center gap-2">
                <div role="status" class="flex gap-3" x-bind:class="shake && 'animate-[ng-shake_.4s]'"
                     x-bind:aria-label="@js(__('identity::station.lock.typed', ['count' => '__N__'])).replace('__N__', pin.length)">
                    @for ($i = 0; $i < 6; $i++)
                        <span class="size-3.5 rounded-full border-2 transition-colors duration-100"
                              x-bind:class="pin.length > {{ $i }} ? 'border-ink bg-ink' : '{{ $i < 4 ? 'border-line-control' : 'border-line' }} bg-transparent'"></span>
                    @endfor
                </div>
                @error('pin')
                    <p role="alert" class="flex items-start gap-2 text-center text-sm font-semibold text-danger">
                        <x-ui.icon name="circle-alert" :size="18" :stroke="2" class="mt-px" />{{ $message }}
                    </p>
                @enderror
            </div>

            <div class="mx-auto grid w-full max-w-[320px] grid-cols-3 gap-2.5">
                @foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9'] as $digit)
                    <button type="button" x-on:click="press('{{ $digit }}')"
                            class="ng-press h-16 rounded-sm border border-line bg-surface text-[26px] font-bold ng-tabular hover:bg-surface-sunken active:bg-surface-sunken">{{ $digit }}</button>
                @endforeach
                <button type="button" x-on:click="back()" aria-label="{{ __('identity::station.lock.delete') }}"
                        class="ng-press flex h-16 items-center justify-center rounded-sm text-ink-muted hover:bg-surface-sunken">
                    <x-ui.icon name="delete" :size="26" />
                </button>
                <button type="button" x-on:click="press('0')"
                        class="ng-press h-16 rounded-sm border border-line bg-surface text-[26px] font-bold ng-tabular hover:bg-surface-sunken active:bg-surface-sunken">0</button>
                <button type="button" x-on:click="submit()" x-bind:disabled="pin.length < 4" wire:loading.attr="disabled" wire:target="open"
                        class="ng-press flex h-16 items-center justify-center gap-1.5 rounded-sm bg-brand text-base font-bold text-on-brand hover:bg-brand-strong disabled:bg-surface-sunken disabled:text-ink-muted">
                    <span wire:loading.remove wire:target="open" class="inline-flex items-center gap-1.5">{{ __('identity::station.lock.open') }}<x-ui.icon name="arrow-right" :size="18" :stroke="2" /></span>
                    <x-ui.icon name="loader-circle" :stroke="2" class="animate-spin" wire:loading wire:target="open" />
                </button>
            </div>

            <p class="text-center text-[13px] leading-[1.45] text-ink-muted">{{ __('identity::station.lock.footnote', ['minutes' => $minutes]) }}</p>
        </div>
    @endif
</div>
