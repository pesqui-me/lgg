<div class="grid gap-6">
    <header class="grid gap-2">
        <p class="text-[13px] font-bold uppercase tracking-[.08em] text-brand-ink">{{ $brand->name }}@if ($place) · {{ $place }}@endif</p>
        <h1 class="text-[44px] font-extrabold leading-none ng-condensed">{{ $greeting }}</h1>
        <p class="text-base text-ink-muted">{{ __('identity::auth.login.intro') }}</p>
    </header>

    <form wire:submit="login" class="grid gap-3.5" novalidate>
        <div class="grid gap-1.5">
            <label for="login-email" class="text-sm font-semibold">{{ __('identity::auth.login.email') }}</label>
            <input id="login-email" type="email" wire:model="email" autocomplete="username" autofocus required inputmode="email"
                   @error('email') aria-invalid="true" aria-describedby="login-email-error" @enderror
                   class="h-12 rounded-sm border border-line-control bg-surface px-3.5 text-base text-ink transition-colors hover:border-ink-muted aria-invalid:border-danger">
            @error('email')
                <p id="login-email-error" role="alert" class="flex items-start gap-2 text-sm font-semibold text-danger">
                    <x-ui.icon name="circle-alert" :size="18" class="mt-px" />{{ $message }}
                </p>
            @enderror
        </div>

        <div class="grid gap-1.5" x-data="{ shown: false }">
            <label for="login-password" class="text-sm font-semibold">{{ __('identity::auth.login.password') }}</label>
            <div class="relative">
                <input id="login-password" x-bind:type="shown ? 'text' : 'password'" type="password" wire:model="password" autocomplete="current-password" required
                       @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror
                       class="h-12 w-full rounded-sm border border-line-control bg-surface pl-3.5 pr-13 text-base text-ink transition-colors hover:border-ink-muted aria-invalid:border-danger">
                <button type="button" x-on:click="shown = ! shown"
                        x-bind:aria-label="shown ? @js(__('identity::auth.login.hide_password')) : @js(__('identity::auth.login.show_password'))"
                        aria-label="{{ __('identity::auth.login.show_password') }}"
                        class="ng-press absolute right-0.5 top-0.5 flex size-11 items-center justify-center rounded-sm text-ink-muted hover:text-ink">
                    <x-ui.icon name="eye" x-show="! shown" />
                    <x-ui.icon name="eye-off" x-show="shown" x-cloak />
                </button>
            </div>
            @error('password')
                <p id="login-password-error" class="text-sm text-danger">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-wrap items-center justify-between gap-x-3 text-sm">
            <label class="inline-flex min-h-11 cursor-pointer items-center gap-2">
                <input type="checkbox" wire:model="remember" class="size-[18px] accent-[var(--ng-ink)]">
                {{ __('identity::auth.login.remember') }}
            </label>
            <a href="{{ route('password.request') }}" class="font-semibold text-brand-ink hover:underline">{{ __('identity::auth.forgot.link') }}</a>
        </div>

        <button type="submit" wire:loading.attr="disabled" wire:target="login"
                class="ng-press flex h-[52px] items-center justify-center gap-2.5 rounded-sm bg-brand text-base font-bold text-on-brand hover:bg-brand-strong disabled:cursor-progress">
            <span wire:loading.remove wire:target="login" class="inline-flex items-center gap-2.5">
                {{ __('identity::auth.login.submit') }}<x-ui.icon name="arrow-right" :stroke="2" />
            </span>
            <span wire:loading.flex wire:target="login" class="items-center gap-2.5">
                <x-ui.icon name="loader-circle" :stroke="2" class="animate-spin" />{{ __('identity::auth.login.submitting') }}
            </span>
        </button>

        @if ($codeNote)
            <p class="text-[13px] leading-[1.45] text-ink-muted">{{ __('identity::auth.login.code_note', ['days' => $days]) }}</p>
        @endif
    </form>
</div>
