<x-layouts::admin :title="__('shell::shell.settings.title')">
    <div class="grid max-w-3xl gap-6">
        <div class="grid gap-2">
            <h1 class="text-[32px] font-extrabold leading-none tracking-tight ng-condensed">{{ __('shell::shell.settings.title') }}</h1>
            <p class="text-ink-muted">{{ __('shell::shell.settings.intro') }}</p>
        </div>
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach ($entries as $entry)
                <li>
                    <a href="{{ $entry->url }}" class="group flex h-full items-start gap-4 rounded-md border border-line bg-surface p-4 transition-[border-color,box-shadow,transform] duration-150 hover:border-line-control hover:shadow-float active:scale-[.99]">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-sm bg-brand-soft text-brand-ink"><x-ui.icon :name="$entry->icon" :size="22" /></span>
                        <span class="grid min-w-0 flex-1 gap-1">
                            <span class="font-bold">{{ $entry->label }}</span>
                            @if ($entry->description)
                                <span class="text-sm leading-snug text-ink-muted">{{ $entry->description }}</span>
                            @endif
                        </span>
                        <x-ui.icon name="chevron-right" class="mt-3 text-ink-muted transition-transform group-hover:translate-x-0.5" :size="18" />
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</x-layouts::admin>
