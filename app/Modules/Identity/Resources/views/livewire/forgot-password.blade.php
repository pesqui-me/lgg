<div class="grid gap-6">
    <x-slot:top>
        <a href="{{ route('login') }}" class="ng-press -ml-2 inline-flex h-11 items-center gap-1.5 rounded-sm pl-2 pr-3 text-[15px] font-semibold hover:bg-surface-sunken">
            <x-ui.icon name="chevron-left" :size="18" />{{ __('identity::auth.forgot.back') }}
        </a>
    </x-slot:top>

    <header class="grid gap-2.5">
        <span class="flex size-14 items-center justify-center rounded-md bg-brand-soft text-brand-ink">
            <x-ui.icon name="lock" :size="28" />
        </span>
        <h1 class="text-[44px] font-extrabold leading-none ng-condensed">{{ __('identity::auth.forgot.title') }}</h1>
        @unless ($sent)
            <p class="text-base leading-[1.45] text-ink-muted">{{ __('identity::auth.forgot.intro') }}</p>
        @endunless
    </header>

    @if ($sent)
        <p role="status" class="flex items-start gap-2.5 rounded-sm border border-success/30 bg-success-soft p-4 text-[15px] font-semibold text-success">
            <x-ui.icon name="check" :size="20" :stroke="2" />{{ __('identity::auth.forgot.sent') }}
        </p>
    @else
        <form wire:submit="send" class="grid gap-3.5" novalidate>
            <div class="grid gap-1.5">
                <label for="forgot-email" class="text-sm font-semibold">{{ __('identity::auth.login.email') }}</label>
                <input id="forgot-email" type="email" wire:model="email" autocomplete="username" autofocus required inputmode="email"
                       @error('email') aria-invalid="true" aria-describedby="forgot-email-error" @enderror
                       class="h-12 rounded-sm border border-line-control bg-surface px-3.5 text-base text-ink transition-colors hover:border-ink-muted aria-invalid:border-danger">
                @error('email')
                    <p id="forgot-email-error" role="alert" class="flex items-start gap-2 text-sm font-semibold text-danger">
                        <x-ui.icon name="circle-alert" :size="18" class="mt-px" />{{ $message }}
                    </p>
                @enderror
            </div>
            <button type="submit" wire:loading.attr="disabled" wire:target="send"
                    class="ng-press flex h-[52px] items-center justify-center gap-2.5 rounded-sm bg-brand text-base font-bold text-on-brand hover:bg-brand-strong disabled:cursor-progress">
                <x-ui.icon name="loader-circle" :stroke="2" class="animate-spin" wire:loading wire:target="send" />
                {{ __('identity::auth.forgot.submit') }}
            </button>
        </form>
    @endif
</div>
