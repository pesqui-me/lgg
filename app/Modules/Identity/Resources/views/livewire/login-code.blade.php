<div class="grid gap-6">
    <x-slot:top>
        <a href="{{ route('login') }}" class="ng-press -ml-2 inline-flex h-11 items-center gap-1.5 rounded-sm pl-2 pr-3 text-[15px] font-semibold hover:bg-surface-sunken">
            <x-ui.icon name="chevron-left" :size="18" />{{ __('identity::auth.code.back') }}
        </a>
    </x-slot:top>

    <header class="grid gap-2.5">
        <span class="flex size-14 items-center justify-center rounded-md bg-brand-soft text-brand-ink">
            <x-ui.icon name="mail" :size="28" />
        </span>
        <p class="text-[13px] font-semibold text-ink-muted">{{ __('identity::auth.code.step') }}</p>
        <h1 class="text-[44px] font-extrabold leading-none ng-condensed">{{ __('identity::auth.code.title') }}</h1>
        <p class="text-base leading-[1.45] text-ink-muted">
            {!! __('identity::auth.code.intro', ['email' => '<strong class="font-semibold text-ink">'.e($email).'</strong>', 'minutes' => $minutes]) !!}
        </p>
    </header>

    @if ($restart)
        <div role="alert" class="grid gap-3 rounded-sm border border-danger/30 bg-danger-soft p-4">
            <p class="flex items-start gap-2 text-[15px] font-semibold text-danger">
                <x-ui.icon name="circle-alert" :size="18" class="mt-0.5" />{{ $errors->first('code') }}
            </p>
            <a href="{{ route('login') }}" class="ng-press inline-flex h-11 items-center justify-center gap-2 rounded-sm bg-chrome px-5 text-[15px] font-semibold text-on-chrome hover:bg-[#3a3a37]">
                {{ __('identity::auth.code.restart') }}
            </a>
        </div>
    @else
        <form wire:submit="verify" class="grid gap-6" novalidate
              x-data="{
                  code: $wire.entangle('code'),
                  focused: false,
                  get digits() { return (this.code || '').replace(/\D/g, '').slice(0, 6) },
                  clean() {
                      this.code = this.digits;
                      if (this.code.length === 6) { $wire.verify() }
                  },
              }">
            <div class="grid gap-2">
                <label for="login-code" class="text-sm font-semibold">{{ __('identity::auth.code.label') }}</label>
                {{-- Un seul vrai champ (collage, saisie automatique du code reçu, lecteur d'écran),
                     posé sur six cases qui affichent les chiffres. --}}
                <div class="relative">
                    <div aria-hidden="true" class="grid grid-cols-6 gap-2">
                        @for ($i = 0; $i < 6; $i++)
                            <span class="flex h-[60px] items-center justify-center rounded-sm bg-surface text-[26px] font-bold ng-tabular transition-colors
                                         {{ $errors->has('code') ? 'border-2 border-danger' : 'border border-line-control' }}"
                                  x-bind:class="digits.length === {{ $i }} && focused ? 'outline-2 outline-offset-1 outline-ink' : ''"
                                  x-text="digits[{{ $i }}] ?? ''"></span>
                        @endfor
                    </div>
                    <input id="login-code" x-model="code" x-on:input="clean()" x-on:focus="focused = true" x-on:blur="focused = false"
                           autofocus type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" maxlength="12"
                           @error('code') aria-invalid="true" aria-describedby="login-code-error" @else aria-describedby="login-code-hint" @enderror
                           class="absolute inset-0 size-full cursor-text rounded-sm bg-transparent text-transparent caret-transparent opacity-[.01] outline-none">
                </div>
                @error('code')
                    <p id="login-code-error" role="alert" class="flex items-center gap-2 text-sm font-semibold text-danger">
                        <x-ui.icon name="circle-alert" :size="18" :stroke="2" />{{ $message }}
                    </p>
                @else
                    <p id="login-code-hint" class="text-[13px] text-ink-muted">{{ __('identity::auth.code.hint') }}</p>
                @enderror
            </div>

            <label class="flex cursor-pointer items-start gap-2.5 rounded-sm border border-line bg-surface px-3.5 py-3">
                <input type="checkbox" wire:model="trust" class="mt-0.5 size-[18px] flex-none accent-[var(--ng-ink)]">
                <span class="grid gap-0.5">
                    <span class="text-[15px] font-semibold">{{ __('identity::auth.code.trust', ['days' => $days]) }}</span>
                    <span class="text-[13px] leading-[1.4] text-ink-muted">{{ __('identity::auth.code.trust_hint') }}</span>
                </span>
            </label>

            <button type="submit" wire:loading.attr="disabled" wire:target="verify"
                    class="ng-press flex h-[52px] items-center justify-center gap-2.5 rounded-sm bg-brand text-base font-bold text-on-brand hover:bg-brand-strong disabled:cursor-progress">
                <span wire:loading.remove wire:target="verify" class="inline-flex items-center gap-2.5">
                    {{ __('identity::auth.code.submit') }}<x-ui.icon name="arrow-right" :stroke="2" />
                </span>
                <span wire:loading.flex wire:target="verify" class="items-center gap-2.5">
                    <x-ui.icon name="loader-circle" :stroke="2" class="animate-spin" />{{ __('identity::auth.code.checking') }}
                </span>
            </button>
        </form>

        <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
            <span class="text-ink-muted">{{ __('identity::auth.code.not_received') }}</span>
            <button type="button" wire:click="resend" wire:loading.attr="disabled" wire:target="resend"
                    class="ng-press h-11 rounded-sm px-3 font-semibold text-brand-ink hover:bg-surface-sunken disabled:opacity-60">
                {{ __('identity::auth.code.resend') }}
            </button>
        </div>
        @if ($notice !== '')
            <p role="status" @class(['-mt-3 flex items-center gap-2 text-sm font-semibold', 'text-danger' => $noticeIsError, 'text-success' => ! $noticeIsError])>
                <x-ui.icon :name="$noticeIsError ? 'circle-alert' : 'check'" :size="18" :stroke="2" />{{ $notice }}
            </p>
        @endif
    @endif
</div>
