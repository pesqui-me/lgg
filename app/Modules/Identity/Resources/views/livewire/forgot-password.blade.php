<x-ui.card>
    <h1 class="mb-2 text-[28px] font-bold leading-tight tracking-tight">{{ __('identity::auth.forgot.title') }}</h1>
    @if ($sent)
        <x-ui.alert tone="success" role="status">{{ __('identity::auth.forgot.sent') }}</x-ui.alert>
    @else
        <p class="mb-6 text-ink-muted">{{ __('identity::auth.forgot.intro') }}</p>
        <form wire:submit="send" class="grid gap-4" novalidate>
            <x-ui.input name="email" type="email" wire:model="email" :label="__('identity::auth.login.email')" autocomplete="username" autofocus required />
            <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled">{{ __('identity::auth.forgot.submit') }}</x-ui.button>
        </form>
    @endif
    <p class="mt-4 text-center text-sm"><a href="{{ route('login') }}" class="font-medium text-brand-ink hover:underline">{{ __('identity::auth.forgot.back') }}</a></p>
</x-ui.card>
