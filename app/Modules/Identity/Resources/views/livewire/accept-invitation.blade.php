@php($k = $reset ? 'reset' : 'invitation')
<x-ui.card>
    <h1 class="mb-2 text-[28px] font-bold leading-tight tracking-tight">{{ __('identity::auth.'.$k.'.title') }}</h1>
    <p class="mb-6 text-ink-muted">{{ __('identity::auth.'.$k.'.intro', ['name' => $name]) }}</p>
    <form wire:submit="accept" class="grid gap-4" novalidate>
        <x-ui.input name="password" type="password" wire:model="password" :label="__('identity::auth.invitation.password')" autocomplete="new-password" required />
        <x-ui.input name="password_confirmation" type="password" wire:model="password_confirmation" :label="__('identity::auth.invitation.password_confirmation')" autocomplete="new-password" required />
        <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled">{{ __('identity::auth.'.$k.'.submit') }}</x-ui.button>
    </form>
</x-ui.card>
