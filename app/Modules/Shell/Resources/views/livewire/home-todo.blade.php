<div wire:poll.60s.visible>
    <x-ui.panel :title="__('shell::shell.home.todo.title')" :flush="$todos !== []">
        @if ($todos !== [])
            <x-slot:actions>
                <span class="rounded-full bg-brand px-2 py-0.5 text-[13px] font-bold text-on-brand ng-tabular">{{ array_sum(array_map(fn ($t) => $t->count, $todos)) }}</span>
            </x-slot:actions>
        @endif

        @if ($todos === [])
            <p class="flex items-center gap-2 text-ink-muted"><x-ui.icon name="check" :size="18" class="text-success" />{{ __('shell::shell.home.todo.none') }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($todos as $todo)
                    <li wire:key="todo-{{ $todo->key }}">
                        <a href="{{ route($todo->route, $todo->parameters) }}" wire:navigate class="ng-press flex min-h-14 items-center gap-3 px-4 py-2.5 hover:bg-surface-sunken sm:px-5">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-sm bg-brand-soft text-brand-ink"><x-ui.icon :name="$todo->icon" :size="18" /></span>
                            <span class="min-w-0 flex-1 font-semibold">{{ trans_choice($todo->label, $todo->count, ['count' => $todo->count]) }}</span>
                            <x-ui.icon name="chevron-right" :size="18" class="text-ink-muted" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>
</div>
