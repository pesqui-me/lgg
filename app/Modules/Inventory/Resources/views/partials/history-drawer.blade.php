{{-- Tiroir « Historique » : chaque mouvement du produit dans la salle, qui l'a fait, et le stock
     juste après. Rien ne s'efface : une erreur se corrige par un mouvement de plus. --}}
<div wire:key="history-drawer" class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" role="dialog" aria-modal="true" aria-labelledby="history-title" x-on:keydown.escape.window="$wire.close()">
    <div x-trap.noscroll="true" class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-lg bg-surface shadow-2xl sm:h-full sm:max-h-none sm:max-w-md sm:rounded-none">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div class="min-w-0">
                <h2 id="history-title" class="truncate text-xl font-extrabold">{{ $history['name'] }}</h2>
                <p class="mt-0.5 text-[13px] text-ink-muted"><span class="font-mono">{{ $history['code'] }}</span> · {{ $branchName }} · {{ $t('history.stock', ['stock' => $history['stock']]) }}</p>
            </div>
            <button type="button" wire:click="close" class="ng-press inline-flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $t('close') }}"><x-ui.icon name="x" :size="20" /></button>
        </div>
        <div class="overflow-y-auto px-5 py-4">
            @if ($history['rows'] === [])
                <p class="text-[15px] text-ink-muted">{{ $t('history.empty') }}</p>
            @else
                <ol class="grid gap-0">
                    @foreach ($history['rows'] as $i => $row)
                        <li wire:key="move-{{ $i }}" class="flex items-start gap-3 border-t border-line py-3 first:border-t-0">
                            <span @class(['mt-0.5 inline-flex h-7 min-w-12 shrink-0 items-center justify-center rounded-xs px-2 text-[13px] font-extrabold tabular-nums', 'bg-success-soft text-success' => $row['quantity'] > 0, 'bg-danger-soft text-danger' => $row['quantity'] < 0, 'bg-surface-sunken text-ink-muted' => $row['quantity'] === 0])>{{ $signed($row['quantity']) }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="text-[15px] font-bold">{{ $row['label'] }}</p>
                                <p class="text-[13px] text-ink-muted">{{ $row['when'] }}@if ($row['by'] !== '') · {{ $row['by'] }}@endif @if ($row['detail'] !== '') · @if ($row['link'])<a href="{{ $row['link'] }}" wire:navigate class="font-semibold text-brand-ink hover:underline">{{ $row['detail'] }}</a>@else{{ $row['detail'] }}@endif @endif</p>
                            </div>
                            <span class="shrink-0 text-right text-[13px] text-ink-muted">{{ $t('history.after') }}<span class="block text-[15px] font-bold tabular-nums text-ink">{{ $row['after'] }}</span></span>
                        </li>
                    @endforeach
                </ol>
                @if ($history['more'])
                    <p class="mt-3 text-[13px] text-ink-muted">{{ $t('history.more') }}</p>
                @endif
            @endif
        </div>
    </div>
</div>
