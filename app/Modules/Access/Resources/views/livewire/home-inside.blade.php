{{-- Accueil : qui est en salle en ce moment, en bref, avec le lien vers la liste complète. --}}
<div wire:poll.60s.visible>
    <x-ui.panel :title="__('access::access.room.inside')" :flush="$rows !== []">
        <x-slot:actions>
            <span class="text-[26px] font-extrabold leading-none ng-condensed ng-tabular">{{ $count }}</span>
        </x-slot:actions>

        @if ($rows === [])
            <p class="text-ink-muted">{{ __('access::access.room.empty') }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($rows as $row)
                    <li wire:key="inside-{{ $row['id'] }}" class="grid grid-cols-[3rem_minmax(0,1fr)] items-center gap-3 px-4 py-2 sm:px-5">
                        <span class="text-sm text-ink-muted ng-tabular">{{ $row['time'] }}</span>
                        <span class="truncate font-semibold">{{ $row['name'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
        <a href="{{ route('access.index') }}" wire:navigate @class(['flex items-center gap-1.5 text-sm font-bold text-brand-ink hover:underline', 'border-t border-line px-4 py-2.5 sm:px-5' => $rows !== [], 'mt-3' => $rows === []])>
            {{ __('access::access.room.see_all') }}<x-ui.icon name="arrow-right" :size="15" />
        </a>
    </x-ui.panel>
</div>
