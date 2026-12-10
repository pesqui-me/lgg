<x-ui.card>
    <h1 class="mb-6 text-[28px] font-bold leading-tight tracking-tight">{{ __('identity::auth.login.title') }}</h1>
    <form wire:submit="login" class="grid gap-4" novalidate>
        <x-ui.input name="email" type="email" wire:model="email" :label="__('identity::auth.login.email')" autocomplete="username" autofocus required />
        <x-ui.input name="password" type="password" wire:model="password" :label="__('identity::auth.login.password')" autocomplete="current-password" required />
        <label class="flex items-center gap-2 text-[15px]">
            <input type="checkbox" wire:model="remember" class="size-5 rounded-xs border-line-control accent-[var(--ng-brand)]">
            {{ __('identity::auth.login.remember') }}
        </label>
        <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled">{{ __('identity::auth.login.submit') }}</x-ui.button>
    </form>
    <p class="mt-4 text-center text-sm"><a href="{{ route('password.request') }}" class="font-medium text-brand-ink hover:underline">{{ __('identity::auth.forgot.link') }}</a></p>
</x-ui.card>
