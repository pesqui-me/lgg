@php($k = $reset ? 'reset' : 'invitation')
<div class="grid gap-6">
    <header class="grid gap-2">
        <p class="text-[13px] font-bold uppercase tracking-[.08em] text-brand-ink">{{ $brand->name }}</p>
        <h1 class="text-[44px] font-extrabold leading-none ng-condensed">{{ __('identity::auth.'.$k.'.title') }}</h1>
        <p class="text-base leading-[1.45] text-ink-muted">{{ __('identity::auth.'.$k.'.intro', ['name' => $name]) }}</p>
    </header>

    <form wire:submit="accept" class="grid gap-3.5" novalidate x-data="{ shown: false }">
        @foreach (['password' => 'identity::auth.invitation.password', 'password_confirmation' => 'identity::auth.invitation.password_confirmation'] as $field => $label)
            <div class="grid gap-1.5">
                <label for="invite-{{ $field }}" class="text-sm font-semibold">{{ __($label) }}</label>
                <div class="relative">
                    <input id="invite-{{ $field }}" x-bind:type="shown ? 'text' : 'password'" type="password" wire:model="{{ $field }}" autocomplete="new-password" required
                           @if ($loop->first) autofocus @endif
                           @error($field) aria-invalid="true" aria-describedby="invite-{{ $field }}-error" @enderror
                           class="h-12 w-full rounded-sm border border-line-control bg-surface pl-3.5 pr-13 text-base text-ink transition-colors hover:border-ink-muted aria-invalid:border-danger">
                    @if ($loop->first)
                        <button type="button" x-on:click="shown = ! shown"
                                x-bind:aria-label="shown ? @js(__('identity::auth.login.hide_password')) : @js(__('identity::auth.login.show_password'))"
                                aria-label="{{ __('identity::auth.login.show_password') }}"
                                class="ng-press absolute right-0.5 top-0.5 flex size-11 items-center justify-center rounded-sm text-ink-muted hover:text-ink">
                            <x-ui.icon name="eye" x-show="! shown" />
                            <x-ui.icon name="eye-off" x-show="shown" x-cloak />
                        </button>
                    @endif
                </div>
                @error($field)
                    <p id="invite-{{ $field }}-error" role="alert" class="flex items-start gap-2 text-sm font-semibold text-danger">
                        <x-ui.icon name="circle-alert" :size="18" class="mt-px" />{{ $message }}
                    </p>
                @enderror
            </div>
        @endforeach
        <button type="submit" wire:loading.attr="disabled" wire:target="accept"
                class="ng-press flex h-[52px] items-center justify-center gap-2.5 rounded-sm bg-brand text-base font-bold text-on-brand hover:bg-brand-strong disabled:cursor-progress">
            <x-ui.icon name="loader-circle" :stroke="2" class="animate-spin" wire:loading wire:target="accept" />
            {{ __('identity::auth.'.$k.'.submit') }}
        </button>
    </form>
</div>
