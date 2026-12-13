<x-layouts::admin :title="__('ui.nav.home')">
    <h1 class="mb-6 text-[28px] font-bold leading-tight tracking-tight">{{ __('ui.home.greeting', ['name' => auth()->user()?->name]) }}</h1>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-ui.card :title="__('ui.home.todo_title')">
            <p class="text-ink-muted">{{ __('ui.home.todo_body') }}</p>
            <x-ui.button variant="secondary" :href="route('notifications.inbox')" class="mt-4">{{ __('ui.nav.notifications') }}</x-ui.button>
        </x-ui.card>
        <x-ui.card :title="__('ui.home.next_title')">
            <p class="text-ink-muted">{{ __('ui.home.next_body') }}</p>
        </x-ui.card>
    </div>
</x-layouts::admin>
